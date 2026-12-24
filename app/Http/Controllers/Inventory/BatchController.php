<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\BatchQuarantineRequest;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\BatchManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BatchController extends Controller
{
    public function __construct(
        private readonly BatchManagementService $batchService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('batches.view');

        $search = trim((string) $request->input('search', ''));
        $itemId = $request->input('item_id');
        $storageLocationId = $request->input('storage_location_id');
        $status = (string) $request->input('status', 'all');
        $onlyWithStock = (string) $request->input('only_with_stock', '1');
        $perPage = min(max((int) $request->input('per_page', 15), 5), 100);

        $allowedSorts = ['expiry_date', 'received_date', 'qty_remaining', 'batch_number'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'expiry_date';
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $todayStr = today()->toDateString();

        $summaryRow = ItemBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->selectRaw(
                "SUM(CASE WHEN qty_remaining > 0 AND status = 'active' AND (expiry_date IS NULL OR DATE(expiry_date) >= ?) THEN 1 ELSE 0 END) as active_batches, ".
                "SUM(CASE WHEN qty_remaining > 0 AND status = 'quarantined' THEN 1 ELSE 0 END) as quarantined_batches, ".
                "SUM(CASE WHEN qty_remaining > 0 AND (status = 'expired' OR (status = 'active' AND expiry_date IS NOT NULL AND DATE(expiry_date) < ?)) THEN 1 ELSE 0 END) as expired_batches, ".
                "SUM(CASE WHEN qty_remaining <= 0 OR status = 'depleted' THEN 1 ELSE 0 END) as depleted_batches",
                [$todayStr, $todayStr]
            )
            ->first();

        $summary = [
            'active_batches' => (int) ($summaryRow?->active_batches ?? 0),
            'quarantined_batches' => (int) ($summaryRow?->quarantined_batches ?? 0),
            'expired_batches' => (int) ($summaryRow?->expired_batches ?? 0),
            'depleted_batches' => (int) ($summaryRow?->depleted_batches ?? 0),
        ];

        $query = ItemBatch::query()
            ->select('item_batches.*')
            ->join('items', 'items.id', '=', 'item_batches.item_id')
            ->where('item_batches.warehouse_id', $warehouseId)
            ->with([
                'item:id,sku,name,item_type,base_unit_id',
                'item.baseUnit:id,code',
                'storageLocation:id,code,name',
                'supplier:id,code,name',
            ]);

        if ($status !== 'depleted' && $onlyWithStock === '1') {
            $query->where('item_batches.qty_remaining', '>', 0);
        }

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(item_batches.batch_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern]);
            });
        }

        if ($itemId !== null && $itemId !== '' && is_numeric($itemId)) {
            $query->where('item_batches.item_id', (int) $itemId);
        }

        if ($storageLocationId !== null && $storageLocationId !== '' && is_numeric($storageLocationId)) {
            $query->where('item_batches.storage_location_id', (int) $storageLocationId);
        }

        if ($status === 'active') {
            $query->where('item_batches.status', BatchStatus::ACTIVE->value)
                ->where(function ($q) use ($todayStr): void {
                    $q->whereNull('item_batches.expiry_date')
                        ->orWhereRaw('DATE(item_batches.expiry_date) >= ?', [$todayStr]);
                });
        } elseif ($status === 'quarantined') {
            $query->where('item_batches.status', BatchStatus::QUARANTINED->value);
        } elseif ($status === 'expired') {
            $query->where(function ($q) use ($todayStr): void {
                $q->where('item_batches.status', BatchStatus::EXPIRED->value)
                    ->orWhere(function ($sub) use ($todayStr): void {
                        $sub->where('item_batches.status', BatchStatus::ACTIVE->value)
                            ->whereNotNull('item_batches.expiry_date')
                            ->whereRaw('DATE(item_batches.expiry_date) < ?', [$todayStr]);
                    });
            });
        } elseif ($status === 'depleted') {
            $query->where(function ($q): void {
                $q->where('item_batches.status', BatchStatus::DEPLETED->value)
                    ->orWhere('item_batches.qty_remaining', '<=', 0);
            });
        }

        if ($sortBy === 'expiry_date') {
            $query->orderByRaw('CASE WHEN item_batches.expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('item_batches.expiry_date', $sortDir);
        } else {
            $query->orderBy("item_batches.{$sortBy}", $sortDir);
        }

        $batches = $query
            ->orderBy('item_batches.id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (ItemBatch $batch) {
                $effectiveStatus = $batch->status === BatchStatus::ACTIVE && $batch->isExpired()
                    ? BatchStatus::EXPIRED
                    : $batch->status;

                return [
                    'id' => $batch->id,
                    'item_id' => $batch->item_id,
                    'item_sku' => $batch->item?->sku,
                    'item_name' => $batch->item?->name,
                    'item_type' => $batch->item?->item_type?->value,
                    'base_unit_code' => $batch->item?->baseUnit?->code,
                    'batch_number' => $batch->batch_number,
                    'storage_location_id' => $batch->storage_location_id,
                    'storage_location_code' => $batch->storageLocation?->code,
                    'storage_location_name' => $batch->storageLocation?->name,
                    'supplier_name' => $batch->supplier?->name,
                    'received_date' => $batch->received_date?->toDateString(),
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'days_until_expiry' => $batch->expiry_date
                        ? (int) today()->diffInDays($batch->expiry_date, false)
                        : null,
                    'is_expired' => $batch->isExpired(),
                    'qty_received' => (float) $batch->qty_received,
                    'qty_remaining' => (float) $batch->qty_remaining,
                    'unit_cost' => $batch->unit_cost !== null ? (float) $batch->unit_cost : null,
                    'status' => $batch->status->value,
                    'effective_status' => $effectiveStatus->value,
                    'effective_status_label' => $effectiveStatus->label(),
                ];
            });

        $items = Item::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'sku', 'name'])
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
            ])
            ->all();

        $locations = $warehouseId > 0 ? StorageLocation::activeSummaryCached($warehouseId) : [];

        return Inertia::render('Inventory/Batches/Index', [
            'batches' => $batches,
            'summary' => $summary,
            'items' => $items,
            'locations' => $locations,
            'filters' => [
                'search' => $search,
                'item_id' => $itemId ? (int) $itemId : null,
                'storage_location_id' => $storageLocationId ? (int) $storageLocationId : null,
                'status' => $status,
                'only_with_stock' => $onlyWithStock,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function quarantine(BatchQuarantineRequest $request, ItemBatch $batch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->batchService->quarantine($batch, (string) $request->validated('reason'), $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Batch {$batch->batch_number} berhasil dipindahkan ke status karantina.");
    }

    public function release(BatchQuarantineRequest $request, ItemBatch $batch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $updated = $this->batchService->release($batch, (string) $request->validated('reason'), $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        if ($updated->status === BatchStatus::EXPIRED) {
            return back()->with('warning', "Karantina batch {$batch->batch_number} dilepas, namun sudah melewati tanggal kedaluwarsa (status: Kedaluwarsa).");
        }

        return back()->with('success', "Batch {$batch->batch_number} berhasil dilepas dari karantina.");
    }
}
