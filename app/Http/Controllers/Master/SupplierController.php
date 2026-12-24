<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreSupplierRequest;
use App\Http\Requests\Master\UpdateSupplierRequest;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Supplier::class);

        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $perPage = min(max((int) $request->input('per_page', 15), 5), 100);

        $allowedSorts = ['code', 'name', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'name';
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Supplier::query()->withCount(['goodsReceipts', 'batches']);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(contact_person, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $suppliers = $query
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Supplier $supplier) => [
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'tax_id' => $supplier->tax_id,
                'notes' => $supplier->notes,
                'is_active' => $supplier->is_active,
                'goods_receipts_count' => (int) $supplier->goods_receipts_count,
                'batches_count' => (int) $supplier->batches_count,
            ]);

        return Inertia::render('Master/Suppliers/Index', [
            'suppliers' => $suppliers,
            'suggestedCode' => $this->generateNextSupplierCode(),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        $supplier = Supplier::query()->create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'contact_person' => $validated['contact_person'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $this->auditLogger->log(
            event: 'supplier.created',
            auditable: $supplier,
            newValues: $supplier->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Supplier baru berhasil ditambahkan.');
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $supplier->toArray();
        $validated = $request->validated();

        $supplier->fill([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'contact_person' => $validated['contact_person'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $supplier->is_active),
        ])->save();

        $this->auditLogger->log(
            event: 'supplier.updated',
            auditable: $supplier,
            oldValues: $oldValues,
            newValues: $supplier->fresh()->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Data supplier berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, Supplier $supplier): RedirectResponse
    {
        Gate::authorize('update', $supplier);

        /** @var User $actor */
        $actor = $request->user();

        $oldStatus = $supplier->is_active;
        $supplier->forceFill(['is_active' => ! $oldStatus])->save();

        $this->auditLogger->log(
            event: 'supplier.status_changed',
            auditable: $supplier,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $supplier->is_active],
            actor: $actor,
        );

        return back()->with(
            'success',
            $supplier->is_active ? 'Supplier diaktifkan kembali.' : 'Supplier berhasil dinonaktifkan.'
        );
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        Gate::authorize('delete', $supplier);

        $isUsed = $supplier->goodsReceipts()->exists()
            || $supplier->batches()->exists()
            || PurchaseRequest::query()->where('suggested_supplier_id', $supplier->id)->exists();

        if ($isUsed) {
            return back()->with(
                'error',
                'Supplier tidak dapat dihapus karena sudah terhubung dengan data batch/transaksi. Nonaktifkan supplier jika tidak lagi bekerja sama.'
            );
        }

        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $supplier->toArray();
        $supplier->delete();

        $this->auditLogger->log(
            event: 'supplier.deleted',
            auditable: $supplier,
            oldValues: $oldValues,
            actor: $actor,
        );

        return back()->with('success', 'Supplier berhasil dihapus.');
    }

    private function generateNextSupplierCode(): string
    {
        $codes = Supplier::query()
            ->where('code', 'like', 'SUP-%')
            ->pluck('code');

        $max = 0;
        foreach ($codes as $code) {
            if (preg_match('/^SUP-(\d+)$/', $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return sprintf('SUP-%04d', $max + 1);
    }
}
