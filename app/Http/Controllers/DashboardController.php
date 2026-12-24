<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\MovementType;
use App\Models\AuditLog;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PatientVisit;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StorageLocation;
use App\Models\SystemSetting;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('dashboard.view');

        $rangeInput = (string) $request->input('range', '14d');
        $rangeDaysMap = [
            '7d' => 7,
            '14d' => 14,
            '30d' => 30,
        ];
        if (! array_key_exists($rangeInput, $rangeDaysMap)) {
            $rangeInput = '14d';
        }
        $rangeDays = $rangeDaysMap[$rangeInput];

        $warehouse = Warehouse::defaultActive();
        $warningDays = (int) SystemSetting::getValue('expiry_warning_days', 60);
        $today = today();
        $warningDate = $today->copy()->addDays($warningDays);
        $startDate = $today->copy()->subDays($rangeDays - 1);
        $startDateStr = $startDate->toDateString();
        $todayStr = $today->toDateString();
        $warehouseId = $warehouse?->id;

        if ($warehouseId) {
            $summary = DB::selectOne(
                'SELECT '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ?) as active_items, '.
                '(SELECT COUNT(*) FROM suppliers WHERE is_active = ?) as active_suppliers, '.
                '(SELECT COUNT(*) FROM storage_locations WHERE warehouse_id = ? AND is_active = ?) as storage_locations, '.
                '(SELECT COALESCE(SUM(qty_on_hand), 0) FROM stock_balances WHERE warehouse_id = ?) as total_stock_units, '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND min_stock > 0 AND COALESCE((SELECT SUM(qty_on_hand) FROM stock_balances WHERE warehouse_id = ? AND item_id = items.id), 0) <= items.min_stock) as low_stock_items',
                [true, true, $warehouseId, true, $warehouseId, true, $warehouseId]
            );
        } else {
            $summary = DB::selectOne(
                'SELECT '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ?) as active_items, '.
                '(SELECT COUNT(*) FROM suppliers WHERE is_active = ?) as active_suppliers, '.
                '0 as storage_locations, '.
                '0 as total_stock_units, '.
                '0 as low_stock_items',
                [true, true]
            );
        }

        $activeItemsCount = (int) ($summary->active_items ?? 0);
        $activeSuppliersCount = (int) ($summary->active_suppliers ?? 0);
        $activeLocationsCount = (int) ($summary->storage_locations ?? 0);
        $totalStockUnits = (float) ($summary->total_stock_units ?? 0.0);
        $lowStockCount = (int) ($summary->low_stock_items ?? 0);

        $nearExpiryCount = 0;
        $expiredCount = 0;
        if ($warehouseId) {
            $warningStr = $warningDate->toDateString();
            $expiredStatus = BatchStatus::EXPIRED->value;
            $activeStatus = BatchStatus::ACTIVE->value;

            $batchStats = ItemBatch::query()
                ->where('warehouse_id', $warehouseId)
                ->where('qty_remaining', '>', 0)
                ->whereNotNull('expiry_date')
                ->selectRaw(
                    'SUM(CASE WHEN status = ? AND expiry_date >= ? AND expiry_date <= ? THEN 1 ELSE 0 END) as near_expiry_count, '.
                    'SUM(CASE WHEN expiry_date < ? OR status = ? THEN 1 ELSE 0 END) as expired_count',
                    [$activeStatus, $todayStr, $warningStr, $todayStr, $expiredStatus]
                )
                ->first();

            $nearExpiryCount = (int) ($batchStats?->near_expiry_count ?? 0);
            $expiredCount = (int) ($batchStats?->expired_count ?? 0);
        }

        $lowStockItems = [];
        $stockHealth = ['safe' => 0, 'low' => 0, 'out' => 0];
        if ($warehouseId) {
            $stockSub = StockBalance::query()
                ->select('item_id', DB::raw('SUM(qty_on_hand) as total_stock'))
                ->where('warehouse_id', $warehouseId)
                ->groupBy('item_id');

            $healthRow = Item::query()
                ->where('items.is_active', true)
                ->leftJoinSub($stockSub, 'sb', 'sb.item_id', '=', 'items.id')
                ->selectRaw(
                    'SUM(CASE WHEN COALESCE(sb.total_stock, 0) <= 0 THEN 1 ELSE 0 END) as out_count, '.
                    'SUM(CASE WHEN COALESCE(sb.total_stock, 0) > 0 AND items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock THEN 1 ELSE 0 END) as low_count, '.
                    'SUM(CASE WHEN COALESCE(sb.total_stock, 0) > 0 AND (items.min_stock <= 0 OR COALESCE(sb.total_stock, 0) > items.min_stock) THEN 1 ELSE 0 END) as safe_count'
                )
                ->first();

            $stockHealth = [
                'safe' => (int) ($healthRow?->safe_count ?? 0),
                'low' => (int) ($healthRow?->low_count ?? 0),
                'out' => (int) ($healthRow?->out_count ?? 0),
            ];

            $lowStockItems = Item::query()
                ->where('items.is_active', true)
                ->select('items.*', DB::raw('COALESCE(sb.total_stock, 0) as total_stock'))
                ->leftJoinSub($stockSub, 'sb', 'sb.item_id', '=', 'items.id')
                ->with('baseUnit:id,code')
                ->where(function ($q): void {
                    $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                        ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
                })
                ->orderByRaw('COALESCE(sb.total_stock, 0) ASC')
                ->orderBy('items.name')
                ->limit(8)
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
        }

        // Daily date axis (zero-filled, Indonesian short date labels)
        $dateKeys = [];
        $dateLabels = [];
        $visitTotalMap = [];
        $visitWithMedMap = [];
        $stockInMap = [];
        $stockOutMap = [];

        for ($i = 0; $i < $rangeDays; $i++) {
            $cursor = $startDate->copy()->addDays($i);
            $key = $cursor->toDateString();
            $dateKeys[] = $key;
            $dateLabels[] = $cursor->locale('id')->translatedFormat('d M');
            $visitTotalMap[$key] = 0;
            $visitWithMedMap[$key] = 0;
            $stockInMap[$key] = 0.0;
            $stockOutMap[$key] = 0.0;
        }

        // Chart 1: Patient visit trend
        $visitsInRange = PatientVisit::query()
            ->whereDate('visit_date', '>=', $startDateStr)
            ->whereDate('visit_date', '<=', $todayStr)
            ->withCount('items')
            ->get(['id', 'visit_date', 'department']);

        $departmentCounts = [];
        foreach ($visitsInRange as $visit) {
            $key = $visit->visit_date?->toDateString();
            if ($key !== null && array_key_exists($key, $visitTotalMap)) {
                $visitTotalMap[$key]++;
                if ((int) ($visit->items_count ?? 0) > 0) {
                    $visitWithMedMap[$key]++;
                }
            }

            $dept = trim((string) ($visit->department ?? ''));
            $deptLabel = $dept !== '' ? $dept : 'Umum / Lainnya';
            $departmentCounts[$deptLabel] = ($departmentCounts[$deptLabel] ?? 0) + 1;
        }

        // Chart 4: Visits by department (top 5 + Lainnya)
        arsort($departmentCounts);
        $deptLabels = [];
        $deptValues = [];
        $otherCount = 0;
        $rank = 0;
        foreach ($departmentCounts as $label => $count) {
            if ($rank < 5) {
                $deptLabels[] = $label;
                $deptValues[] = $count;
            } else {
                $otherCount += $count;
            }
            $rank++;
        }
        if ($otherCount > 0) {
            $deptLabels[] = 'Lainnya';
            $deptValues[] = $otherCount;
        }

        // Chart 2: Stock flow (in vs out) & Chart 3: Top 5 medicines used
        $topMedicines = [];
        if ($warehouseId) {
            $movementsInRange = StockMovement::query()
                ->where('warehouse_id', $warehouseId)
                ->whereDate('moved_at', '>=', $startDateStr)
                ->whereDate('moved_at', '<=', $todayStr)
                ->whereIn('movement_type', [
                    MovementType::RECEIPT->value,
                    MovementType::ISSUE->value,
                    MovementType::RETURN_OUT->value,
                ])
                ->get(['moved_at', 'movement_type', 'qty_change']);

            foreach ($movementsInRange as $movement) {
                $key = $movement->moved_at ? Carbon::parse($movement->moved_at)->toDateString() : null;
                if ($key === null || ! array_key_exists($key, $stockInMap)) {
                    continue;
                }
                $change = (float) $movement->qty_change;
                if ($movement->movement_type === MovementType::RECEIPT && $change > 0) {
                    $stockInMap[$key] += $change;
                } elseif (in_array($movement->movement_type, [MovementType::ISSUE, MovementType::RETURN_OUT], true)) {
                    $stockOutMap[$key] += abs($change);
                }
            }

            $topRows = StockMovement::query()
                ->join('items', 'items.id', '=', 'stock_movements.item_id')
                ->leftJoin('units', 'units.id', '=', 'items.base_unit_id')
                ->where('stock_movements.warehouse_id', $warehouseId)
                ->where('stock_movements.movement_type', MovementType::ISSUE->value)
                ->whereDate('stock_movements.moved_at', '>=', $startDateStr)
                ->whereDate('stock_movements.moved_at', '<=', $todayStr)
                ->selectRaw('items.name as item_name, COALESCE(units.code, \'\') as unit_code, SUM(ABS(stock_movements.qty_change)) as total_qty')
                ->groupBy('items.id', 'items.name', 'units.code')
                ->orderByDesc('total_qty')
                ->limit(5)
                ->get();

            $topMedicines = $topRows->map(fn ($row): array => [
                'name' => (string) $row->item_name,
                'unit' => (string) $row->unit_code,
                'qty' => round((float) $row->total_qty, 2),
            ])->all();
        }

        $activeKits = FirstAidKit::query()
            ->active()
            ->with('items')
            ->orderBy('code')
            ->get();

        $p3kTotal = $activeKits->count();
        $p3kNeedsAttention = 0;

        $firstAidKits = $activeKits->map(function (FirstAidKit $kit) use (&$p3kNeedsAttention): array {
            $shortageCount = $kit->items->filter(
                fn (FirstAidKitItem $line): bool => (float) $line->current_qty < (float) $line->standard_qty
            )->count();
            $isOverdue = $kit->isOverdueForCheck();
            $needsRefill = $shortageCount > 0 || $kit->last_condition === 'needs_refill';
            if ($isOverdue || $needsRefill || $kit->last_condition === 'damaged') {
                $p3kNeedsAttention++;
            }

            return [
                'id' => $kit->id,
                'code' => $kit->code,
                'name' => $kit->name,
                'location' => $kit->location,
                'pic_name' => $kit->pic_name,
                'last_checked_at' => $kit->last_checked_at?->toIso8601String(),
                'last_condition' => $kit->last_condition,
                'is_overdue' => $isOverdue,
                'needs_refill' => $needsRefill,
                'shortage_count' => $shortageCount,
                'items_count' => $kit->items->count(),
            ];
        })->all();

        $storageLocations = $warehouseId
            ? StorageLocation::activeSummaryCached($warehouseId)
            : [];

        $recentActivities = AuditLog::query()
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->select([
                'audit_logs.id',
                'audit_logs.event',
                'audit_logs.reason',
                'audit_logs.ip_address',
                'audit_logs.created_at',
                DB::raw("COALESCE(users.name, 'Sistem') as user_name"),
            ])
            ->orderByDesc('audit_logs.created_at')
            ->limit(10)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'event' => $log->event,
                'user_name' => $log->user_name,
                'reason' => $log->reason,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();

        $recentVisits = PatientVisit::query()
            ->with(['handler:id,name', 'items.item:id,name,base_unit_id', 'items.item.baseUnit:id,code', 'items.inputUnit:id,code'])
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (PatientVisit $v): array => [
                'id' => $v->id,
                'visit_number' => $v->visit_number,
                'visit_date' => $v->visit_date?->toDateString(),
                'employee_name' => $v->employee_name,
                'department' => $v->department,
                'complaint' => $v->complaint,
                'medicines_summary' => $v->items->isNotEmpty()
                    ? $v->items->map(function ($line): string {
                        $displayQty = $line->input_qty !== null ? (float) $line->input_qty : (float) $line->qty;
                        $displayUnit = $line->inputUnit?->code ?? $line->item?->baseUnit?->code ?? '';

                        return ($line->item?->name ?? 'Obat').' ('.rtrim(rtrim(number_format($displayQty, 2, ',', '.'), '0'), ',').' '.$displayUnit.')';
                    })->implode(', ')
                    : 'Tanpa obat',
                'handler_name' => $v->handler?->name ?? 'Sistem',
            ])
            ->all();

        $visitsToday = PatientVisit::query()->whereDate('visit_date', $todayStr)->count();
        $visitsThisMonth = PatientVisit::query()->whereDate('visit_date', '>=', $today->copy()->startOfMonth()->toDateString())->count();

        return Inertia::render('Dashboard/Index', [
            'metrics' => [
                'active_items' => $activeItemsCount,
                'active_suppliers' => $activeSuppliersCount,
                'storage_locations' => $activeLocationsCount,
                'total_stock_units' => $totalStockUnits,
                'low_stock_items' => $lowStockCount,
                'near_expiry_batches' => $nearExpiryCount,
                'expired_batches' => $expiredCount,
                'p3k_total' => $p3kTotal,
                'p3k_needs_attention' => $p3kNeedsAttention,
                'visits_today' => $visitsToday,
                'visits_this_month' => $visitsThisMonth,
            ],
            'charts' => [
                'visitTrend' => [
                    'labels' => $dateLabels,
                    'total' => array_values($visitTotalMap),
                    'with_medicine' => array_values($visitWithMedMap),
                ],
                'stockFlow' => [
                    'labels' => $dateLabels,
                    'stock_in' => array_map(fn (float $v): float => round($v, 2), array_values($stockInMap)),
                    'stock_out' => array_map(fn (float $v): float => round($v, 2), array_values($stockOutMap)),
                ],
                'topMedicines' => $topMedicines,
                'visitsByDepartment' => [
                    'labels' => $deptLabels,
                    'counts' => $deptValues,
                ],
                'stockHealth' => $stockHealth,
            ],
            'range' => $rangeInput,
            'lastUpdatedAt' => now()->toIso8601String(),
            'recentVisits' => $recentVisits,
            'lowStockItems' => $lowStockItems,
            'firstAidKits' => $firstAidKits,
            'storageLocations' => $storageLocations,
            'recentActivities' => $recentActivities,
            'warningDays' => $warningDays,
        ]);
    }
}
