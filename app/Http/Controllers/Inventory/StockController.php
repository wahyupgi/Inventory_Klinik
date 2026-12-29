<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('stocks.view');

        $search = trim((string) $request->input('search', ''));
        $tab = (string) $request->input('tab', 'all');
        $itemType = (string) $request->input('item_type', '');
        $categoryId = $request->input('category_id');
        $stockStatus = (string) $request->input('stock_status', 'all');
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);

        $allowedSorts = ['sku', 'name', 'total_stock', 'min_stock', 'last_movement_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'name';
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id;
        $todayStr = today()->toDateString();

        $stockSubquery = StockBalance::query()
            ->select([
                'item_id',
                DB::raw('SUM(qty_on_hand) as total_stock'),
                DB::raw('SUM(CASE WHEN avg_unit_cost IS NOT NULL THEN qty_on_hand * avg_unit_cost ELSE 0 END) as stock_value'),
                DB::raw('MAX(last_movement_at) as last_movement_at'),
            ])
            ->where('warehouse_id', $warehouseId ?? 0)
            ->groupBy('item_id');

        $batchSubquery = ItemBatch::query()
            ->select([
                'item_id',
                DB::raw("SUM(CASE WHEN status = 'active' AND (expiry_date IS NULL OR DATE(expiry_date) >= '{$todayStr}') THEN 1 ELSE 0 END) as active_batches_count"),
                DB::raw("SUM(CASE WHEN status = 'quarantined' THEN 1 ELSE 0 END) as quarantined_batches_count"),
                DB::raw("SUM(CASE WHEN status = 'expired' OR (expiry_date IS NOT NULL AND DATE(expiry_date) < '{$todayStr}') THEN 1 ELSE 0 END) as expired_batches_count"),
                DB::raw("MIN(CASE WHEN status = 'active' AND expiry_date IS NOT NULL AND DATE(expiry_date) >= '{$todayStr}' THEN DATE(expiry_date) END) as nearest_expiry_date"),
            ])
            ->where('warehouse_id', $warehouseId ?? 0)
            ->where('qty_remaining', '>', 0)
            ->groupBy('item_id');

        $summaryRow = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->selectRaw(
                'COUNT(items.id) as total_items, '.
                'COALESCE(SUM(COALESCE(sb.total_stock, 0)), 0) as total_stock_units, '.
                'SUM(CASE WHEN items.min_stock > 0 AND COALESCE(sb.total_stock, 0) > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock THEN 1 ELSE 0 END) as low_stock_items, '.
                'SUM(CASE WHEN COALESCE(sb.total_stock, 0) <= 0 THEN 1 ELSE 0 END) as out_of_stock_items, '.
                'COALESCE(SUM(COALESCE(sb.stock_value, 0)), 0) as total_stock_value'
            )
            ->first();

        $summary = [
            'total_items' => (int) ($summaryRow?->total_items ?? 0),
            'total_stock_units' => (float) ($summaryRow?->total_stock_units ?? 0),
            'low_stock_items' => (int) ($summaryRow?->low_stock_items ?? 0),
            'out_of_stock_items' => (int) ($summaryRow?->out_of_stock_items ?? 0),
            'total_stock_value' => (float) ($summaryRow?->total_stock_value ?? 0),
        ];

        $query = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->select([
                'items.*',
                DB::raw('COALESCE(sb.total_stock, 0) as total_stock'),
                DB::raw('COALESCE(sb.stock_value, 0) as stock_value'),
                'sb.last_movement_at',
                DB::raw('COALESCE(ib.active_batches_count, 0) as active_batches_count'),
                DB::raw('COALESCE(ib.quarantined_batches_count, 0) as quarantined_batches_count'),
                DB::raw('COALESCE(ib.expired_batches_count, 0) as expired_batches_count'),
                'ib.nearest_expiry_date',
            ])
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->leftJoinSub($batchSubquery, 'ib', 'ib.item_id', '=', 'items.id')
            ->withExists([
                'batches',
                'stockBalances',
                'stockMovements',
                'goodsReceiptItems',
                'goodsIssueItems',
                'stockOpnameItems',
                'purchaseRequestItems',
                'firstAidKitItems',
                'firstAidKitInspectionItems',
                'patientVisitItems',
            ])
            ->with([
                'category:id,code,name,item_type',
                'baseUnit:id,code,name,allow_decimal',
                'unitConversions' => fn ($q) => $q->where('is_active', true)->with('fromUnit:id,code,name'),
                'batches' => function ($q) use ($warehouseId): void {
                    $q->where('warehouse_id', $warehouseId ?? 0)
                        ->where('qty_remaining', '>', 0)
                        ->with([
                            'storageLocation:id,code,name',
                            'supplier:id,code,name',
                        ])
                        ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                        ->orderBy('expiry_date')
                        ->orderBy('received_date')
                        ->orderBy('id');
                },
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(items.barcode, '')) LIKE ?", [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(items.generic_name, '')) LIKE ?", [$pattern]);
            });
        }

        if ($itemType !== '' && ItemType::tryFrom($itemType) !== null) {
            $query->where('items.item_type', $itemType);
        }

        if ($categoryId !== null && $categoryId !== '' && is_numeric($categoryId)) {
            $query->where('items.category_id', (int) $categoryId);
        }

        match ($stockStatus) {
            'available' => $query->whereRaw('COALESCE(sb.total_stock, 0) > 0'),
            'low' => $query->whereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock'),
            'out_of_stock' => $query->whereRaw('COALESCE(sb.total_stock, 0) <= 0'),
            'needs_restock' => $query->where(function ($q): void {
                $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                    ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
            }),
            'overstock' => $query->whereRaw('items.max_stock IS NOT NULL AND items.max_stock > 0 AND COALESCE(sb.total_stock, 0) > items.max_stock'),
            default => null,
        };

        if ($sortBy === 'total_stock') {
            $query->orderByRaw("COALESCE(sb.total_stock, 0) {$sortDir}");
        } elseif ($sortBy === 'last_movement_at') {
            $query->orderBy('sb.last_movement_at', $sortDir);
        } else {
            $query->orderBy("items.{$sortBy}", $sortDir);
        }

        $stocks = $query
            ->orderBy('items.id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Item $item) {
                $totalStock = (float) ($item->getAttribute('total_stock') ?? 0);
                $minStock = (float) $item->min_stock;
                $maxStock = $item->max_stock !== null ? (float) $item->max_stock : null;
                $stockValue = (float) ($item->getAttribute('stock_value') ?? 0);
                $avgUnitCost = $totalStock > 0 && $stockValue > 0 ? round($stockValue / $totalStock, 2) : null;

                if ($totalStock <= 0) {
                    $status = 'out_of_stock';
                } elseif ($minStock > 0 && $totalStock <= $minStock) {
                    $status = 'low';
                } elseif ($maxStock !== null && $maxStock > 0 && $totalStock > $maxStock) {
                    $status = 'overstock';
                } else {
                    $status = 'normal';
                }

                $nearestRaw = $item->getAttribute('nearest_expiry_date');
                $nearestDate = $nearestRaw ? Carbon::parse((string) $nearestRaw)->toDateString() : null;
                $nearestDays = $nearestDate ? (int) today()->diffInDays(Carbon::parse($nearestDate), false) : null;

                $lastMovedRaw = $item->getAttribute('last_movement_at');
                $lastMovedAt = $lastMovedRaw ? Carbon::parse((string) $lastMovedRaw)->toIso8601String() : null;

                return [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'barcode' => $item->barcode,
                    'name' => $item->name,
                    'generic_name' => $item->generic_name,
                    'item_type' => $item->item_type->value,
                    'category_id' => $item->category_id,
                    'category_name' => $item->category?->name,
                    'base_unit_id' => $item->base_unit_id,
                    'base_unit_code' => $item->baseUnit?->code,
                    'unit_conversions' => $item->unitConversions
                        ->map(fn ($conversion): array => [
                            'id' => $conversion->id,
                            'from_unit_id' => $conversion->from_unit_id,
                            'from_unit_code' => $conversion->fromUnit?->code,
                            'from_unit_name' => $conversion->fromUnit?->name,
                            'conversion_factor' => (float) $conversion->conversion_factor,
                        ])
                        ->values()
                        ->all(),
                    'description' => $item->description,
                    'is_active' => $item->is_active,
                    'has_history' => (bool) (
                        $item->batches_exists
                        || $item->stock_balances_exists
                        || $item->stock_movements_exists
                        || $item->goods_receipt_items_exists
                        || $item->goods_issue_items_exists
                        || $item->stock_opname_items_exists
                        || $item->purchase_request_items_exists
                        || $item->first_aid_kit_items_exists
                        || $item->first_aid_kit_inspection_items_exists
                        || $item->patient_visit_items_exists
                    ),
                    'track_batch' => $item->track_batch,
                    'track_expiry' => $item->track_expiry,
                    'min_stock' => $minStock,
                    'max_stock' => $maxStock,
                    'total_stock' => $totalStock,
                    'stock_status' => $status,
                    'avg_unit_cost' => $avgUnitCost,
                    'stock_value' => $stockValue > 0 ? $stockValue : null,
                    'active_batches_count' => (int) ($item->getAttribute('active_batches_count') ?? 0),
                    'quarantined_batches_count' => (int) ($item->getAttribute('quarantined_batches_count') ?? 0),
                    'expired_batches_count' => (int) ($item->getAttribute('expired_batches_count') ?? 0),
                    'nearest_expiry_date' => $nearestDate,
                    'nearest_expiry_days' => $nearestDays,
                    'last_movement_at' => $lastMovedAt,
                    'batches' => $item->batches->map(function (ItemBatch $batch) {
                        $effectiveStatus = $batch->status === BatchStatus::ACTIVE && $batch->isExpired()
                            ? BatchStatus::EXPIRED
                            : $batch->status;

                        return [
                            'id' => $batch->id,
                            'batch_number' => $batch->batch_number,
                            'storage_location_code' => $batch->storageLocation?->code,
                            'storage_location_name' => $batch->storageLocation?->name,
                            'supplier_name' => $batch->supplier?->name,
                            'expiry_date' => $batch->expiry_date?->toDateString(),
                            'days_until_expiry' => $batch->expiry_date
                                ? (int) today()->diffInDays($batch->expiry_date, false)
                                : null,
                            'qty_remaining' => (float) $batch->qty_remaining,
                            'unit_cost' => $batch->unit_cost !== null ? (float) $batch->unit_cost : null,
                            'status' => $effectiveStatus->value,
                            'status_label' => $effectiveStatus->label(),
                        ];
                    })->values()->all(),
                ];
            });

        $settings = SystemSetting::allCached();
        $criticalDays = (int) ($settings['expiry_critical_days'] ?? 30);
        $warningDays = (int) ($settings['expiry_warning_days'] ?? 60);
        $noticeDays = (int) ($settings['expiry_notice_days'] ?? 90);
        $warningEndStr = today()->addDays($warningDays)->toDateString();

        $lowStockSuggestions = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->select('items.*', DB::raw('COALESCE(sb.total_stock, 0) as total_stock'))
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->with('baseUnit:id,code')
            ->where(function ($q): void {
                $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                    ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
            })
            ->orderByRaw('COALESCE(sb.total_stock, 0) ASC')
            ->orderBy('items.name')
            ->get()
            ->map(function (Item $item): array {
                $total = (float) ($item->getAttribute('total_stock') ?? 0);
                $min = (float) $item->min_stock;
                $max = $item->max_stock !== null ? (float) $item->max_stock : null;
                $target = $max !== null && $max > $min ? $max : max($min * 2, 10);

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'base_unit_id' => $item->base_unit_id,
                    'base_unit_code' => $item->baseUnit?->code ?? '',
                    'total_stock' => $total,
                    'min_stock' => $min,
                    'suggested_qty' => max(1, ceil($target - $total)),
                    'track_expiry' => (bool) $item->track_expiry,
                ];
            })
            ->all();

        $expiryAlerts = $warehouseId
            ? ItemBatch::query()
                ->where('warehouse_id', $warehouseId)
                ->where('qty_remaining', '>', 0)
                ->whereNotNull('expiry_date')
                ->whereHas('item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
                ->where(function ($q) use ($warningEndStr): void {
                    $q->whereRaw('DATE(expiry_date) <= ?', [$warningEndStr])
                        ->orWhere('status', BatchStatus::EXPIRED->value);
                })
                ->with(['item:id,sku,name,base_unit_id', 'item.baseUnit:id,code'])
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->get()
                ->map(function (ItemBatch $batch) use ($criticalDays, $warningDays): array {
                    $days = $batch->expiry_date
                        ? (int) today()->diffInDays($batch->expiry_date, false)
                        : 0;
                    $level = ($days < 0 || $batch->status === BatchStatus::EXPIRED)
                        ? 'expired'
                        : ($days <= $criticalDays ? 'critical' : ($days <= $warningDays ? 'warning' : 'notice'));

                    return [
                        'id' => $batch->id,
                        'item_id' => $batch->item_id,
                        'item_name' => $batch->item?->name ?? 'Barang',
                        'base_unit_id' => $batch->item?->base_unit_id,
                        'base_unit_code' => $batch->item?->baseUnit?->code ?? '',
                        'expiry_date' => $batch->expiry_date?->toDateString(),
                        'days_until_expiry' => $days,
                        'alert_level' => $level,
                        'qty_remaining' => (float) $batch->qty_remaining,
                    ];
                })
                ->all()
            : [];

        $recentMovements = $warehouseId
            ? StockMovement::query()
                ->where('warehouse_id', $warehouseId)
                ->whereHas('item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
                ->with(['item:id,name,base_unit_id', 'item.baseUnit:id,code', 'creator:id,name'])
                ->orderByDesc('moved_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (StockMovement $m) => [
                    'id' => $m->id,
                    'item_name' => $m->item?->name ?? 'Barang',
                    'base_unit_code' => $m->item?->baseUnit?->code ?? '',
                    'movement_type' => $m->movement_type->value,
                    'movement_type_label' => $m->movement_type->label(),
                    'reference_number' => $m->reference_number,
                    'qty_change' => (float) $m->qty_change,
                    'qty_after' => (float) $m->qty_after,
                    'notes' => $m->notes,
                    'creator_name' => $m->creator?->name ?? 'Sistem',
                    'moved_at' => $m->moved_at?->toIso8601String(),
                ])
                ->all()
            : [];

        $categories = collect(ItemCategory::activeOptionsCached())
            ->filter(fn (array $cat): bool => $cat['item_type'] !== ItemType::CLINIC_SUPPLY->value)
            ->values()
            ->all();

        return Inertia::render('Inventory/Stocks/Index', [
            'stocks' => $stocks,
            'summary' => $summary,
            'categories' => $categories,
            'units' => Unit::activeOptionsCached(),
            'lowStockSuggestions' => $lowStockSuggestions,
            'expiryAlerts' => $expiryAlerts,
            'expiryThresholds' => [
                'critical_days' => $criticalDays,
                'warning_days' => $warningDays,
                'notice_days' => $noticeDays,
            ],
            'recentMovements' => $recentMovements,
            'tab' => $tab,
            'filters' => [
                'search' => $search,
                'item_type' => $itemType,
                'category_id' => $categoryId ? (int) $categoryId : null,
                'stock_status' => $stockStatus,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }
}
