<?php

namespace App\Services\Analytics;

use App\Enums\DocumentStatus;
use App\Enums\ItemType;
use App\Models\FirstAidKitInspection;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceiptItem;
use App\Models\PatientVisit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KpiPeriodService
{
    public const MONTH_SHORT_LABELS = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    public const MONTH_FULL_LABELS = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    /**
     * @return array{
     *     labels: array<int, string>,
     *     visits_total_series: array<int, int>,
     *     visits_with_medicine_series: array<int, int>,
     *     stock_in_series: array<int, float>,
     *     stock_out_series: array<int, float>,
     *     department_counts: array<string, int>,
     *     totals: array{
     *         visits_total: int,
     *         visits_with_medicine: int,
     *         visits_without_medicine: int,
     *         stock_in: float,
     *         stock_out: float,
     *         p3k_inspections: int,
     *     }
     * }
     */
    public function yearlyBreakdown(int $year, ?int $warehouseId): array
    {
        $yearStartStr = Carbon::create($year, 1, 1)->startOfDay()->toDateString();
        $yearEndStr = Carbon::create($year, 12, 31)->endOfDay()->toDateString();

        $monthlyBuckets = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyBuckets[$m] = [
                'visits_total' => 0,
                'visits_with_medicine' => 0,
                'visits_without_medicine' => 0,
                'stock_in' => 0.0,
                'stock_out' => 0.0,
                'p3k_inspections' => 0,
            ];
        }

        $departmentCounts = [];

        $visitsInYear = PatientVisit::query()
            ->whereDate('visit_date', '>=', $yearStartStr)
            ->whereDate('visit_date', '<=', $yearEndStr)
            ->withCount('items')
            ->get(['id', 'visit_date', 'department']);

        foreach ($visitsInYear as $visit) {
            if ($visit->visit_date) {
                $monthNum = (int) $visit->visit_date->month;
                if (isset($monthlyBuckets[$monthNum])) {
                    $monthlyBuckets[$monthNum]['visits_total']++;
                    if ((int) ($visit->items_count ?? 0) > 0) {
                        $monthlyBuckets[$monthNum]['visits_with_medicine']++;
                    } else {
                        $monthlyBuckets[$monthNum]['visits_without_medicine']++;
                    }
                }
            }

            $dept = trim((string) ($visit->department ?? ''));
            $deptLabel = $dept !== '' ? $dept : 'Umum / Lainnya';
            $departmentCounts[$deptLabel] = ($departmentCounts[$deptLabel] ?? 0) + 1;
        }

        if ($warehouseId) {
            $receiptRows = GoodsReceiptItem::query()
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                ->join('items', 'items.id', '=', 'goods_receipt_items.item_id')
                ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
                ->where('goods_receipts.warehouse_id', $warehouseId)
                ->where('goods_receipts.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_receipts.receipt_date', '>=', $yearStartStr)
                ->whereDate('goods_receipts.receipt_date', '<=', $yearEndStr)
                ->select([
                    'goods_receipts.receipt_date',
                    DB::raw('SUM(goods_receipt_items.base_qty) as total_qty'),
                ])
                ->groupBy('goods_receipts.receipt_date')
                ->get();

            foreach ($receiptRows as $row) {
                if (! $row->receipt_date) {
                    continue;
                }
                $monthNum = (int) Carbon::parse((string) $row->receipt_date)->month;
                if (isset($monthlyBuckets[$monthNum])) {
                    $monthlyBuckets[$monthNum]['stock_in'] += (float) $row->total_qty;
                }
            }

            $issueRows = GoodsIssueItem::query()
                ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                ->join('items', 'items.id', '=', 'goods_issue_items.item_id')
                ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
                ->where('goods_issues.warehouse_id', $warehouseId)
                ->where('goods_issues.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_issues.issue_date', '>=', $yearStartStr)
                ->whereDate('goods_issues.issue_date', '<=', $yearEndStr)
                ->select([
                    'goods_issues.issue_date',
                    DB::raw('SUM(goods_issue_items.base_qty) as total_qty'),
                ])
                ->groupBy('goods_issues.issue_date')
                ->get();

            foreach ($issueRows as $row) {
                if (! $row->issue_date) {
                    continue;
                }
                $monthNum = (int) Carbon::parse((string) $row->issue_date)->month;
                if (isset($monthlyBuckets[$monthNum])) {
                    $monthlyBuckets[$monthNum]['stock_out'] += (float) $row->total_qty;
                }
            }
        }

        $inspectionsInYear = FirstAidKitInspection::query()
            ->whereDate('inspected_at', '>=', $yearStartStr)
            ->whereDate('inspected_at', '<=', $yearEndStr)
            ->get(['id', 'inspected_at']);

        foreach ($inspectionsInYear as $inspection) {
            if (! $inspection->inspected_at) {
                continue;
            }
            $monthNum = (int) $inspection->inspected_at->month;
            if (isset($monthlyBuckets[$monthNum])) {
                $monthlyBuckets[$monthNum]['p3k_inspections']++;
            }
        }

        $visitsTotalSeries = [];
        $visitsWithMedicineSeries = [];
        $stockInSeries = [];
        $stockOutSeries = [];
        $totals = [
            'visits_total' => 0,
            'visits_with_medicine' => 0,
            'visits_without_medicine' => 0,
            'stock_in' => 0.0,
            'stock_out' => 0.0,
            'p3k_inspections' => 0,
        ];

        for ($m = 1; $m <= 12; $m++) {
            $bucket = $monthlyBuckets[$m];
            $stockInRounded = round($bucket['stock_in'], 2);
            $stockOutRounded = round($bucket['stock_out'], 2);

            $visitsTotalSeries[] = $bucket['visits_total'];
            $visitsWithMedicineSeries[] = $bucket['visits_with_medicine'];
            $stockInSeries[] = $stockInRounded;
            $stockOutSeries[] = $stockOutRounded;

            $totals['visits_total'] += $bucket['visits_total'];
            $totals['visits_with_medicine'] += $bucket['visits_with_medicine'];
            $totals['visits_without_medicine'] += $bucket['visits_without_medicine'];
            $totals['stock_in'] += $bucket['stock_in'];
            $totals['stock_out'] += $bucket['stock_out'];
            $totals['p3k_inspections'] += $bucket['p3k_inspections'];
        }

        $totals['stock_in'] = round($totals['stock_in'], 2);
        $totals['stock_out'] = round($totals['stock_out'], 2);

        return [
            'labels' => array_values(self::MONTH_SHORT_LABELS),
            'visits_total_series' => $visitsTotalSeries,
            'visits_with_medicine_series' => $visitsWithMedicineSeries,
            'stock_in_series' => $stockInSeries,
            'stock_out_series' => $stockOutSeries,
            'department_counts' => $departmentCounts,
            'totals' => $totals,
        ];
    }
}
