<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockMovementController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('stock_movements.view');

        $search = trim((string) $request->input('search', ''));
        $itemId = $request->input('item_id');
        $batchId = $request->input('batch_id');
        $movementType = (string) $request->input('movement_type', '');
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        $perPage = min(max((int) $request->input('per_page', 20), 5), 100);

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;

        $baseQuery = StockMovement::query()
            ->select('stock_movements.*')
            ->join('items', 'items.id', '=', 'stock_movements.item_id')
            ->leftJoin('item_batches', 'item_batches.id', '=', 'stock_movements.batch_id')
            ->where('stock_movements.warehouse_id', $warehouseId);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $baseQuery->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(stock_movements.reference_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(stock_movements.notes, '')) LIKE ?", [$pattern])
                    ->orWhereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(item_batches.batch_number, '')) LIKE ?", [$pattern]);
            });
        }

        if ($itemId !== null && $itemId !== '' && is_numeric($itemId)) {
            $baseQuery->where('stock_movements.item_id', (int) $itemId);
        }

        if ($batchId !== null && $batchId !== '' && is_numeric($batchId)) {
            $baseQuery->where('stock_movements.batch_id', (int) $batchId);
        }

        if ($movementType !== '' && MovementType::tryFrom($movementType) !== null) {
            $baseQuery->where('stock_movements.movement_type', $movementType);
        }

        if ($dateFrom !== '') {
            $baseQuery->whereDate('stock_movements.moved_at', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $baseQuery->whereDate('stock_movements.moved_at', '<=', $dateTo);
        }

        $summaryRow = (clone $baseQuery)
            ->reorder()
            ->selectRaw(
                'COUNT(stock_movements.id) as total_movements, '.
                'COALESCE(SUM(CASE WHEN stock_movements.qty_change > 0 THEN stock_movements.qty_change ELSE 0 END), 0) as total_in, '.
                'COALESCE(SUM(CASE WHEN stock_movements.qty_change < 0 THEN ABS(stock_movements.qty_change) ELSE 0 END), 0) as total_out, '.
                'COALESCE(SUM(stock_movements.qty_change), 0) as net_change'
            )
            ->first();

        $summary = [
            'total_movements' => (int) ($summaryRow?->total_movements ?? 0),
            'total_in' => (float) ($summaryRow?->total_in ?? 0),
            'total_out' => (float) ($summaryRow?->total_out ?? 0),
            'net_change' => (float) ($summaryRow?->net_change ?? 0),
        ];

        $movements = $baseQuery
            ->with([
                'item:id,sku,name,base_unit_id',
                'item.baseUnit:id,code',
                'batch:id,batch_number,expiry_date',
                'creator:id,name',
            ])
            ->orderByDesc('stock_movements.moved_at')
            ->orderByDesc('stock_movements.id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (StockMovement $m) => [
                'id' => $m->id,
                'item_id' => $m->item_id,
                'item_sku' => $m->item?->sku,
                'item_name' => $m->item?->name,
                'base_unit_code' => $m->item?->baseUnit?->code,
                'batch_id' => $m->batch_id,
                'batch_number' => $m->batch?->batch_number,
                'movement_type' => $m->movement_type->value,
                'movement_type_label' => $m->movement_type->label(),
                'reference_type' => $m->reference_type,
                'reference_id' => $m->reference_id,
                'reference_number' => $m->reference_number,
                'qty_before' => (float) $m->qty_before,
                'qty_change' => (float) $m->qty_change,
                'qty_after' => (float) $m->qty_after,
                'unit_cost' => $m->unit_cost !== null ? (float) $m->unit_cost : null,
                'notes' => $m->notes,
                'creator_name' => $m->creator?->name ?? 'Sistem',
                'moved_at' => $m->moved_at?->toIso8601String(),
            ]);

        $selectedBatch = null;
        if ($batchId !== null && $batchId !== '' && is_numeric($batchId)) {
            $batchRecord = ItemBatch::query()
                ->with('item:id,sku,name')
                ->find((int) $batchId);

            if ($batchRecord) {
                $selectedBatch = [
                    'id' => $batchRecord->id,
                    'batch_number' => $batchRecord->batch_number,
                    'item_sku' => $batchRecord->item?->sku,
                    'item_name' => $batchRecord->item?->name,
                ];
            }
        }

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

        $movementTypes = array_map(
            fn (MovementType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            MovementType::cases()
        );

        return Inertia::render('Inventory/Movements/Index', [
            'movements' => $movements,
            'summary' => $summary,
            'items' => $items,
            'movementTypes' => $movementTypes,
            'selectedBatch' => $selectedBatch,
            'filters' => [
                'search' => $search,
                'item_id' => $itemId ? (int) $itemId : null,
                'batch_id' => $batchId ? (int) $batchId : null,
                'movement_type' => $movementType,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'per_page' => $perPage,
            ],
        ]);
    }
}
