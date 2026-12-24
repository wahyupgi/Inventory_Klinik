<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreUnitRequest;
use App\Http\Requests\Master\UpdateUnitRequest;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceiptItem;
use App\Models\ItemUnitConversion;
use App\Models\PurchaseRequestItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Unit::class);

        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $allowDecimal = (string) $request->input('allow_decimal', 'all');
        $perPage = min(max((int) $request->input('per_page', 15), 5), 100);

        $allowedSorts = ['code', 'name', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'name';
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Unit::query()->withCount([
            'items',
            'fromUnitConversions',
            'toUnitConversions',
        ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern]);
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($allowDecimal === 'yes') {
            $query->where('allow_decimal', true);
        } elseif ($allowDecimal === 'no') {
            $query->where('allow_decimal', false);
        }

        $units = $query
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Unit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'allow_decimal' => $unit->allow_decimal,
                'is_active' => $unit->is_active,
                'items_count' => (int) $unit->items_count,
                'conversions_count' => (int) $unit->from_unit_conversions_count + (int) $unit->to_unit_conversions_count,
            ]);

        return Inertia::render('Master/Units/Index', [
            'units' => $units,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'allow_decimal' => $allowDecimal,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StoreUnitRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        $unit = Unit::query()->create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'allow_decimal' => (bool) ($validated['allow_decimal'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $this->auditLogger->log(
            event: 'unit.created',
            auditable: $unit,
            newValues: $unit->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Satuan barang berhasil ditambahkan.');
    }

    public function update(UpdateUnitRequest $request, Unit $unit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $unit->toArray();
        $validated = $request->validated();

        $unit->fill([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'allow_decimal' => (bool) ($validated['allow_decimal'] ?? $unit->allow_decimal),
            'is_active' => (bool) ($validated['is_active'] ?? $unit->is_active),
        ])->save();

        $this->auditLogger->log(
            event: 'unit.updated',
            auditable: $unit,
            oldValues: $oldValues,
            newValues: $unit->fresh()->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Satuan barang berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, Unit $unit): RedirectResponse
    {
        Gate::authorize('update', $unit);

        /** @var User $actor */
        $actor = $request->user();

        $oldStatus = $unit->is_active;
        $unit->forceFill(['is_active' => ! $oldStatus])->save();

        $this->auditLogger->log(
            event: 'unit.status_changed',
            auditable: $unit,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $unit->is_active],
            actor: $actor,
        );

        return back()->with(
            'success',
            $unit->is_active ? 'Satuan diaktifkan kembali.' : 'Satuan berhasil dinonaktifkan.'
        );
    }

    public function destroy(Request $request, Unit $unit): RedirectResponse
    {
        Gate::authorize('delete', $unit);

        $isUsed = $unit->items()->exists()
            || ItemUnitConversion::query()
                ->where('from_unit_id', $unit->id)
                ->orWhere('to_unit_id', $unit->id)
                ->exists()
            || GoodsReceiptItem::query()->where('input_unit_id', $unit->id)->exists()
            || GoodsIssueItem::query()->where('input_unit_id', $unit->id)->exists()
            || PurchaseRequestItem::query()->where('unit_id', $unit->id)->exists();

        if ($isUsed) {
            return back()->with(
                'error',
                'Satuan tidak dapat dihapus karena sudah digunakan pada barang/konversi/transaksi. Nonaktifkan satuan jika tidak lagi digunakan.'
            );
        }

        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $unit->toArray();
        $unit->delete();

        $this->auditLogger->log(
            event: 'unit.deleted',
            auditable: $unit,
            oldValues: $oldValues,
            actor: $actor,
        );

        return back()->with('success', 'Satuan berhasil dihapus.');
    }
}
