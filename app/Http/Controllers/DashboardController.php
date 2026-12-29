<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitInspection;
use App\Models\FirstAidKitItem;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PatientVisit;
use App\Models\StockBalance;
use App\Models\SystemSetting;
use App\Models\Warehouse;
use App\Services\Analytics\KpiPeriodService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, KpiPeriodService $kpiService): Response
    {
        Gate::authorize('dashboard.view');

        $user = $request->user();
        $canViewVisits = $user?->can('patient_visits.view') ?? false;
        $canViewStocks = $user?->can('stocks.view') ?? false;
        $canViewClinicSupplies = ($user?->can('stocks.view') ?? false)
            || ($user?->can('goods_receipts.view') ?? false)
            || ($user?->can('goods_issues.view') ?? false);
        $canViewP3k = $user?->can('first_aid_kits.view') ?? false;

        $today = today();

        $monthShortLabels = KpiPeriodService::MONTH_SHORT_LABELS;
        $monthFullLabels = KpiPeriodService::MONTH_FULL_LABELS;

        $rangeInput = (string) $request->input('range', 'month');
        if ($rangeInput === '7d') {
            $rangeInput = 'week';
        }
        $allowedRanges = ['week', 'month', 'year'];
        if (! in_array($rangeInput, $allowedRanges, true)) {
            $rangeInput = 'month';
        }

        $maxAllowedYear = $today->year + 1;
        $prefPeriod = (string) ($request->user()?->preferences['kpi_period'] ?? '');
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $prefPeriod, $matches) === 1) {
            $selectedYear = (int) $matches[1];
            $selectedMonth = (int) $matches[2];
        } else {
            $selectedYear = $today->year;
            $selectedMonth = $today->month;
        }

        if ($request->filled('year')) {
            $overrideYear = (int) $request->input('year');
            if ($overrideYear >= 2020 && $overrideYear <= $maxAllowedYear) {
                $selectedYear = $overrideYear;
            }
        }
        if ($request->filled('month')) {
            $overrideMonth = (int) $request->input('month');
            if ($overrideMonth >= 1 && $overrideMonth <= 12) {
                $selectedMonth = $overrideMonth;
            }
        }
        if ($selectedYear < 2020 || $selectedYear > $maxAllowedYear) {
            $selectedYear = $today->year;
        }

        $warehouse = Warehouse::defaultActive();
        $warningDays = (int) SystemSetting::getValue('expiry_warning_days', 60);
        $warningDate = $today->copy()->addDays($warningDays);
        $todayStr = $today->toDateString();
        $warehouseId = $warehouse?->id;
        $clinicSupplyType = ItemType::CLINIC_SUPPLY->value;

        if ($rangeInput === 'year') {
            $startDate = Carbon::create($selectedYear, 1, 1)->startOfDay();
            $endDate = Carbon::create($selectedYear, 12, 31)->endOfDay();
            $periodLabel = "Jan – Des {$selectedYear}";
        } elseif ($rangeInput === 'month') {
            $startDate = Carbon::create($selectedYear, $selectedMonth, 1)->startOfDay();
            $endDate = $startDate->copy()->endOfMonth();
            $periodLabel = "{$monthFullLabels[$selectedMonth]} {$selectedYear}";
        } else {
            if ($selectedYear === $today->year && $selectedMonth === $today->month) {
                $endDate = $today->copy()->endOfDay();
            } else {
                $endDate = Carbon::create($selectedYear, $selectedMonth, 1)->endOfMonth();
            }
            $startDate = $endDate->copy()->subDays(6)->startOfDay();
            if ($startDate->month === $endDate->month && $startDate->year === $endDate->year) {
                $periodLabel = $startDate->format('d').' – '.$endDate->format('d').' '.$monthShortLabels[(int) $endDate->month].' '.$endDate->year;
            } else {
                $periodLabel = $startDate->format('d').' '.$monthShortLabels[(int) $startDate->month].' – '.$endDate->format('d').' '.$monthShortLabels[(int) $endDate->month].' '.$endDate->year;
            }
        }

        $startDateStr = $startDate->toDateString();
        $endDateStr = $endDate->toDateString();

        if ($warehouseId) {
            $summary = DB::selectOne(
                'SELECT '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND item_type != ?) as active_items, '.
                '(SELECT COUNT(*) FROM suppliers WHERE is_active = ?) as active_suppliers, '.
                '(SELECT COUNT(*) FROM storage_locations WHERE warehouse_id = ? AND is_active = ?) as storage_locations, '.
                '(SELECT COALESCE(SUM(sb.qty_on_hand), 0) FROM stock_balances sb INNER JOIN items i ON i.id = sb.item_id WHERE sb.warehouse_id = ? AND i.item_type != ?) as total_stock_units, '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND item_type != ? AND (COALESCE((SELECT SUM(qty_on_hand) FROM stock_balances WHERE warehouse_id = ? AND item_id = items.id), 0) <= 0 OR (items.min_stock > 0 AND COALESCE((SELECT SUM(qty_on_hand) FROM stock_balances WHERE warehouse_id = ? AND item_id = items.id), 0) <= items.min_stock))) as low_stock_items, '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND item_type = ?) as clinic_supply_total_items, '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND item_type = ? AND (COALESCE((SELECT SUM(qty_on_hand) FROM stock_balances WHERE warehouse_id = ? AND item_id = items.id), 0) <= 0 OR (items.min_stock > 0 AND COALESCE((SELECT SUM(qty_on_hand) FROM stock_balances WHERE warehouse_id = ? AND item_id = items.id), 0) <= items.min_stock))) as clinic_supply_low_stock_items',
                [
                    true, $clinicSupplyType,
                    true,
                    $warehouseId, true,
                    $warehouseId, $clinicSupplyType,
                    true, $clinicSupplyType, $warehouseId, $warehouseId,
                    true, $clinicSupplyType,
                    true, $clinicSupplyType, $warehouseId, $warehouseId,
                ]
            );
        } else {
            $summary = DB::selectOne(
                'SELECT '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND item_type != ?) as active_items, '.
                '(SELECT COUNT(*) FROM suppliers WHERE is_active = ?) as active_suppliers, '.
                '0 as storage_locations, '.
                '0 as total_stock_units, '.
                '0 as low_stock_items, '.
                '(SELECT COUNT(*) FROM items WHERE is_active = ? AND item_type = ?) as clinic_supply_total_items, '.
                '0 as clinic_supply_low_stock_items',
                [true, $clinicSupplyType, true, true, $clinicSupplyType]
            );
        }

        $activeItemsCount = (int) ($summary->active_items ?? 0);
        $activeSuppliersCount = (int) ($summary->active_suppliers ?? 0);
        $activeLocationsCount = (int) ($summary->storage_locations ?? 0);
        $totalStockUnits = (float) ($summary->total_stock_units ?? 0.0);
        $lowStockCount = (int) ($summary->low_stock_items ?? 0);
        $clinicSupplyTotalItems = (int) ($summary->clinic_supply_total_items ?? 0);
        $clinicSupplyLowStockItems = (int) ($summary->clinic_supply_low_stock_items ?? 0);

        $nearExpiryCount = 0;
        $expiredCount = 0;
        if ($warehouseId) {
            $warningStr = $warningDate->toDateString();

            $expiryAlertBatches = ItemBatch::query()
                ->join('items', 'items.id', '=', 'item_batches.item_id')
                ->where('items.item_type', '!=', $clinicSupplyType)
                ->where('item_batches.warehouse_id', $warehouseId)
                ->where('item_batches.qty_remaining', '>', 0)
                ->whereNotNull('item_batches.expiry_date')
                ->where(function ($q) use ($warningStr): void {
                    $q->whereDate('item_batches.expiry_date', '<=', $warningStr)
                        ->orWhere('item_batches.status', BatchStatus::EXPIRED->value);
                })
                ->get(['item_batches.expiry_date', 'item_batches.status']);

            foreach ($expiryAlertBatches as $batch) {
                if ($batch->status === BatchStatus::EXPIRED || ($batch->expiry_date && $batch->expiry_date->lt($today))) {
                    $expiredCount++;
                } else {
                    $nearExpiryCount++;
                }
            }
        }

        $lowStockItems = [];
        $lowStockClinicSupplies = [];
        $stockHealth = ['safe' => 0, 'low' => 0, 'out' => 0];
        if ($warehouseId) {
            $stockSub = StockBalance::query()
                ->select('item_id', DB::raw('SUM(qty_on_hand) as total_stock'))
                ->where('warehouse_id', $warehouseId)
                ->groupBy('item_id');

            $healthRow = Item::query()
                ->where('items.is_active', true)
                ->where('items.item_type', '!=', $clinicSupplyType)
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

            $mapLowStock = function (Item $item): array {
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
            };

            $lowStockItems = $canViewStocks
                ? Item::query()
                    ->where('items.is_active', true)
                    ->where('items.item_type', '!=', $clinicSupplyType)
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
                    ->map($mapLowStock)
                    ->all()
                : [];

            $lowStockClinicSupplies = $canViewClinicSupplies
                ? Item::query()
                    ->where('items.is_active', true)
                    ->where('items.item_type', $clinicSupplyType)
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
                    ->map($mapLowStock)
                    ->all()
                : [];
        }

        // Active-period charts & metrics
        $dateLabels = [];
        $visitTotalSeries = [];
        $visitWithMedSeries = [];
        $stockInSeries = [];
        $stockOutSeries = [];
        $departmentCounts = [];

        $visitsInPeriodCount = 0;
        $visitsWithMedicineInPeriodCount = 0;
        $stockInInPeriod = 0.0;
        $stockOutInPeriod = 0.0;
        $p3kInspectionsInPeriodCount = 0;

        if ($rangeInput === 'year') {
            $yearly = $kpiService->yearlyBreakdown($selectedYear, $warehouseId);
            $dateLabels = $yearly['labels'];
            $visitTotalSeries = $canViewVisits ? $yearly['visits_total_series'] : array_fill(0, count($dateLabels), 0);
            $visitWithMedSeries = $canViewVisits ? $yearly['visits_with_medicine_series'] : array_fill(0, count($dateLabels), 0);
            $stockInSeries = $yearly['stock_in_series'];
            $stockOutSeries = $yearly['stock_out_series'];
            $departmentCounts = $canViewVisits ? $yearly['department_counts'] : [];

            $visitsInPeriodCount = $canViewVisits ? $yearly['totals']['visits_total'] : 0;
            $visitsWithMedicineInPeriodCount = $canViewVisits ? $yearly['totals']['visits_with_medicine'] : 0;
            $stockInInPeriod = $yearly['totals']['stock_in'];
            $stockOutInPeriod = $yearly['totals']['stock_out'];
            $p3kInspectionsInPeriodCount = $canViewP3k ? $yearly['totals']['p3k_inspections'] : 0;
        } else {
            $visitTotalMap = [];
            $visitWithMedMap = [];
            $stockInMap = [];
            $stockOutMap = [];

            $cursor = $startDate->copy()->startOfDay();
            $endDay = $endDate->copy()->startOfDay();
            while ($cursor->lte($endDay)) {
                $key = $cursor->toDateString();
                $dateLabels[] = $cursor->format('d').' '.$monthShortLabels[(int) $cursor->month];
                $visitTotalMap[$key] = 0;
                $visitWithMedMap[$key] = 0;
                $stockInMap[$key] = 0.0;
                $stockOutMap[$key] = 0.0;
                $cursor->addDay();
            }

            if ($canViewVisits) {
                $visitsInRange = PatientVisit::query()
                    ->whereDate('visit_date', '>=', $startDateStr)
                    ->whereDate('visit_date', '<=', $endDateStr)
                    ->withCount('items')
                    ->get(['id', 'visit_date', 'department']);

                foreach ($visitsInRange as $visit) {
                    $key = $visit->visit_date?->toDateString();
                    if ($key !== null && array_key_exists($key, $visitTotalMap)) {
                        $visitTotalMap[$key]++;
                        $visitsInPeriodCount++;
                        if ((int) ($visit->items_count ?? 0) > 0) {
                            $visitWithMedMap[$key]++;
                            $visitsWithMedicineInPeriodCount++;
                        }
                    }

                    $dept = trim((string) ($visit->department ?? ''));
                    $deptLabel = $dept !== '' ? $dept : 'Umum / Lainnya';
                    $departmentCounts[$deptLabel] = ($departmentCounts[$deptLabel] ?? 0) + 1;
                }
            }

            if ($warehouseId) {
                $receiptRows = GoodsReceiptItem::query()
                    ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                    ->join('items', 'items.id', '=', 'goods_receipt_items.item_id')
                    ->where('items.item_type', '!=', $clinicSupplyType)
                    ->where('goods_receipts.warehouse_id', $warehouseId)
                    ->where('goods_receipts.status', DocumentStatus::POSTED->value)
                    ->whereDate('goods_receipts.receipt_date', '>=', $startDateStr)
                    ->whereDate('goods_receipts.receipt_date', '<=', $endDateStr)
                    ->select([
                        'goods_receipts.receipt_date',
                        DB::raw('SUM(goods_receipt_items.base_qty) as total_qty'),
                    ])
                    ->groupBy('goods_receipts.receipt_date')
                    ->get();

                foreach ($receiptRows as $row) {
                    $key = $row->receipt_date ? Carbon::parse((string) $row->receipt_date)->toDateString() : null;
                    if ($key === null || ! array_key_exists($key, $stockInMap)) {
                        continue;
                    }
                    $qty = (float) $row->total_qty;
                    $stockInMap[$key] += $qty;
                    $stockInInPeriod += $qty;
                }

                $issueRows = GoodsIssueItem::query()
                    ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                    ->join('items', 'items.id', '=', 'goods_issue_items.item_id')
                    ->where('items.item_type', '!=', $clinicSupplyType)
                    ->where('goods_issues.warehouse_id', $warehouseId)
                    ->where('goods_issues.status', DocumentStatus::POSTED->value)
                    ->whereDate('goods_issues.issue_date', '>=', $startDateStr)
                    ->whereDate('goods_issues.issue_date', '<=', $endDateStr)
                    ->select([
                        'goods_issues.issue_date',
                        DB::raw('SUM(goods_issue_items.base_qty) as total_qty'),
                    ])
                    ->groupBy('goods_issues.issue_date')
                    ->get();

                foreach ($issueRows as $row) {
                    $key = $row->issue_date ? Carbon::parse((string) $row->issue_date)->toDateString() : null;
                    if ($key === null || ! array_key_exists($key, $stockOutMap)) {
                        continue;
                    }
                    $qty = (float) $row->total_qty;
                    $stockOutMap[$key] += $qty;
                    $stockOutInPeriod += $qty;
                }
            }

            $p3kInspectionsInPeriodCount = $canViewP3k
                ? FirstAidKitInspection::query()
                    ->whereDate('inspected_at', '>=', $startDateStr)
                    ->whereDate('inspected_at', '<=', $endDateStr)
                    ->count()
                : 0;

            $visitTotalSeries = array_values($visitTotalMap);
            $visitWithMedSeries = array_values($visitWithMedMap);
            $stockInSeries = array_map(fn (float $v): float => round($v, 2), array_values($stockInMap));
            $stockOutSeries = array_map(fn (float $v): float => round($v, 2), array_values($stockOutMap));
            $stockInInPeriod = round($stockInInPeriod, 2);
            $stockOutInPeriod = round($stockOutInPeriod, 2);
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

        // Chart 3: Top 5 medicines used in active period
        $topMedicines = [];
        if ($warehouseId) {
            $topRows = GoodsIssueItem::query()
                ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                ->join('items', 'items.id', '=', 'goods_issue_items.item_id')
                ->leftJoin('units', 'units.id', '=', 'items.base_unit_id')
                ->where('goods_issues.warehouse_id', $warehouseId)
                ->where('goods_issues.status', DocumentStatus::POSTED->value)
                ->whereIn('goods_issues.issue_type', [
                    IssueType::CLINIC_USE->value,
                    IssueType::P3K_REFILL->value,
                    IssueType::UNIT_DISTRIBUTION->value,
                ])
                ->where('items.item_type', '!=', $clinicSupplyType)
                ->whereDate('goods_issues.issue_date', '>=', $startDateStr)
                ->whereDate('goods_issues.issue_date', '<=', $endDateStr)
                ->selectRaw("items.name as item_name, COALESCE(units.code, '') as unit_code, SUM(goods_issue_items.base_qty) as total_qty")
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

        $p3kTotal = 0;
        $p3kNeedsAttention = 0;
        $firstAidKits = [];

        if ($canViewP3k) {
            $activeKits = FirstAidKit::query()
                ->active()
                ->with('items')
                ->orderBy('code')
                ->get();

            $p3kTotal = $activeKits->count();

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

            usort($firstAidKits, function (array $a, array $b): int {
                $priority = function (array $kit): int {
                    if ($kit['last_condition'] === 'damaged') {
                        return 0;
                    }
                    if ($kit['needs_refill'] || $kit['shortage_count'] > 0) {
                        return 1;
                    }
                    if ($kit['is_overdue']) {
                        return 2;
                    }

                    return 3;
                };

                $cmp = $priority($a) <=> $priority($b);

                return $cmp !== 0 ? $cmp : strcmp((string) $a['code'], (string) $b['code']);
            });
        }

        $recentVisits = $canViewVisits
            ? PatientVisit::query()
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
                ->all()
            : [];

        $visitsToday = $canViewVisits
            ? PatientVisit::query()->whereDate('visit_date', $todayStr)->count()
            : 0;
        $visitsThisMonth = $canViewVisits
            ? PatientVisit::query()->whereDate('visit_date', '>=', $today->copy()->startOfMonth()->toDateString())->count()
            : 0;

        return Inertia::render('Dashboard/Index', [
            'metrics' => [
                'active_items' => $activeItemsCount,
                'active_suppliers' => $activeSuppliersCount,
                'storage_locations' => $activeLocationsCount,
                'total_stock_units' => $totalStockUnits,
                'low_stock_items' => $lowStockCount,
                'clinic_supply_total_items' => $clinicSupplyTotalItems,
                'clinic_supply_low_stock_items' => $clinicSupplyLowStockItems,
                'near_expiry_batches' => $nearExpiryCount,
                'expired_batches' => $expiredCount,
                'p3k_total' => $p3kTotal,
                'p3k_needs_attention' => $p3kNeedsAttention,
                'visits_today' => $visitsToday,
                'visits_this_month' => $visitsThisMonth,
                'visits_in_period' => $visitsInPeriodCount,
                'visits_with_medicine_in_period' => $visitsWithMedicineInPeriodCount,
                'stock_in_in_period' => $stockInInPeriod,
                'stock_out_in_period' => $stockOutInPeriod,
                'p3k_inspections_in_period' => $p3kInspectionsInPeriodCount,
            ],
            'charts' => [
                'visitTrend' => [
                    'labels' => $dateLabels,
                    'total' => $visitTotalSeries,
                    'with_medicine' => $visitWithMedSeries,
                ],
                'stockFlow' => [
                    'labels' => $dateLabels,
                    'stock_in' => $stockInSeries,
                    'stock_out' => $stockOutSeries,
                ],
                'topMedicines' => $topMedicines,
                'visitsByDepartment' => [
                    'labels' => $deptLabels,
                    'counts' => $deptValues,
                ],
                'stockHealth' => $stockHealth,
            ],
            'range' => $rangeInput,
            'year' => $selectedYear,
            'month' => $selectedMonth,
            'kpiPeriod' => sprintf('%04d-%02d', $selectedYear, $selectedMonth),
            'isCurrentPeriod' => $today->betweenIncluded($startDate, $endDate),
            'periodLabel' => $periodLabel,
            'lastUpdatedAt' => now()->toIso8601String(),
            'recentVisits' => $recentVisits,
            'lowStockItems' => $lowStockItems,
            'lowStockClinicSupplies' => $lowStockClinicSupplies,
            'firstAidKits' => $firstAidKits,
            'warningDays' => $warningDays,
        ]);
    }
}
