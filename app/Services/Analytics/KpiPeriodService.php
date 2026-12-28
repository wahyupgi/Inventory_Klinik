<?php

namespace App\Services\Analytics;

use App\Enums\MovementType;
use App\Models\FirstAidKitInspection;
use App\Models\PatientVisit;
use App\Models\StockMovement;
use Carbon\Carbon;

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
            $movementsInYear = StockMovement::query()
                ->where('warehouse_id', $warehouseId)
                ->whereDate('moved_at', '>=', $yearStartStr)
                ->whereDate('moved_at', '<=', $yearEndStr)
                ->whereIn('movement_type', [
                    MovementType::RECEIPT->value,
                    MovementType::ISSUE->value,
                    MovementType::RETURN_OUT->value,
                ])
                ->get(['moved_at', 'movement_type', 'qty_change']);

            foreach ($movementsInYear as $movement) {
                if (! $movement->moved_at) {
                    continue;
                }
                $monthNum = (int) Carbon::parse($movement->moved_at)->month;
                if (! isset($monthlyBuckets[$monthNum])) {
                    continue;
                }
                $change = (float) $movement->qty_change;
                if ($movement->movement_type === MovementType::RECEIPT && $change > 0) {
                    $monthlyBuckets[$monthNum]['stock_in'] += $change;
                } elseif (in_array($movement->movement_type, [MovementType::ISSUE, MovementType::RETURN_OUT], true)) {
                    $monthlyBuckets[$monthNum]['stock_out'] += abs($change);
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
