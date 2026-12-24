<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreStorageLocationRequest;
use App\Http\Requests\Master\UpdateStorageLocationRequest;
use App\Http\Requests\Master\UpdateWarehouseRequest;
use App\Models\GoodsReceiptItem;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Warehouse::class);

        $search = trim((string) $request->input('search', ''));
        $zoneType = (string) $request->input('zone_type', '');
        $status = (string) $request->input('status', 'all');

        $warehouse = Warehouse::query()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        $locations = $warehouse
            ? StorageLocation::query()
                ->where('warehouse_id', $warehouse->id)
                ->withCount('batches')
                ->when($search !== '', function ($q) use ($search): void {
                    $pattern = '%'.mb_strtolower($search).'%';
                    $q->where(function ($inner) use ($pattern): void {
                        $inner->whereRaw('LOWER(code) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(name) LIKE ?', [$pattern]);
                    });
                })
                ->when($zoneType !== '', fn ($q) => $q->where('zone_type', $zoneType))
                ->when($status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
                ->orderBy('code')
                ->get()
                ->map(fn (StorageLocation $loc) => [
                    'id' => $loc->id,
                    'warehouse_id' => $loc->warehouse_id,
                    'code' => $loc->code,
                    'name' => $loc->name,
                    'zone_type' => $loc->zone_type,
                    'description' => $loc->description,
                    'is_active' => $loc->is_active,
                    'batches_count' => (int) $loc->batches_count,
                ])
                ->all()
            : [];

        return Inertia::render('Master/Warehouses/Index', [
            'warehouse' => $warehouse ? [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'address' => $warehouse->address,
                'is_default' => $warehouse->is_default,
                'is_active' => $warehouse->is_active,
            ] : null,
            'locations' => $locations,
            'filters' => [
                'search' => $search,
                'zone_type' => $zoneType,
                'status' => $status,
            ],
        ]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $warehouse->only(['name', 'address']);
        $validated = $request->validated();

        $warehouse->fill([
            'name' => trim($validated['name']),
            'address' => $validated['address'] ?? null,
        ])->save();

        $this->auditLogger->log(
            event: 'warehouse.updated',
            auditable: $warehouse,
            oldValues: $oldValues,
            newValues: $warehouse->only(['name', 'address']),
            actor: $actor,
        );

        return back()->with('success', 'Profil gudang berhasil diperbarui.');
    }

    public function storeLocation(StoreStorageLocationRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        $location = StorageLocation::query()->create([
            'warehouse_id' => $validated['warehouse_id'],
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'zone_type' => $validated['zone_type'] ?? 'general',
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $this->auditLogger->log(
            event: 'storage_location.created',
            auditable: $location,
            newValues: $location->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Lokasi penyimpanan baru berhasil ditambahkan.');
    }

    public function updateLocation(UpdateStorageLocationRequest $request, StorageLocation $location): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $location->toArray();
        $validated = $request->validated();

        $location->fill([
            'warehouse_id' => $validated['warehouse_id'],
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'zone_type' => $validated['zone_type'] ?? 'general',
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $location->is_active),
        ])->save();

        $this->auditLogger->log(
            event: 'storage_location.updated',
            auditable: $location,
            oldValues: $oldValues,
            newValues: $location->fresh()->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Lokasi penyimpanan berhasil diperbarui.');
    }

    public function toggleLocationStatus(Request $request, StorageLocation $location): RedirectResponse
    {
        Gate::authorize('manageLocations', Warehouse::class);

        /** @var User $actor */
        $actor = $request->user();

        $oldStatus = $location->is_active;
        $location->forceFill(['is_active' => ! $oldStatus])->save();

        $this->auditLogger->log(
            event: 'storage_location.status_changed',
            auditable: $location,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $location->is_active],
            actor: $actor,
        );

        return back()->with(
            'success',
            $location->is_active ? 'Lokasi penyimpanan diaktifkan kembali.' : 'Lokasi penyimpanan dinonaktifkan.'
        );
    }

    public function destroyLocation(Request $request, StorageLocation $location): RedirectResponse
    {
        Gate::authorize('manageLocations', Warehouse::class);

        $isUsed = $location->batches()->exists()
            || GoodsReceiptItem::query()->where('storage_location_id', $location->id)->exists();

        if ($isUsed) {
            return back()->with(
                'error',
                'Lokasi penyimpanan tidak dapat dihapus karena sudah terhubung dengan data batch/penerimaan. Nonaktifkan lokasi jika tidak lagi dipakai.'
            );
        }

        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $location->toArray();
        $location->delete();

        $this->auditLogger->log(
            event: 'storage_location.deleted',
            auditable: $location,
            oldValues: $oldValues,
            actor: $actor,
        );

        return back()->with('success', 'Lokasi penyimpanan berhasil dihapus.');
    }
}
