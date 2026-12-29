<?php

namespace App\Services\Export;

use App\Enums\BatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitItem;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PatientVisit;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\SystemSetting;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClinicReportBuilder
{
    /**
     * @var array<int, string>
     */
    public const ALLOWED_TYPES = [
        'stocks',
        'low_stock',
        'expiry',
        'movements',
        'goods_receipts',
        'goods_issues',
        'first_aid_kits',
        'patient_visits',
        'clinic_supplies_in',
        'clinic_supplies_out',
        'clinic_supplies_stock',
        'clinic_supplies_history',
    ];

    /**
     * @return array{
     *     report_type: string,
     *     title: string,
     *     subtitle: string,
     *     period_label: string|null,
     *     file_prefix: string,
     *     orientation: 'portrait'|'landscape',
     *     summary: array<int, array{label: string, value: string}>,
     *     sheets: array<int, array{name: string, title: string, columns: array<int, string>, rows: array<int, array<int, string|int|float>>}>
     * }
     */
    public function build(string $type, Request $request): array
    {
        return match ($type) {
            'stocks' => $this->buildStocksReport($request),
            'low_stock' => $this->buildLowStockReport($request),
            'expiry' => $this->buildExpiryReport($request),
            'movements' => $this->buildMovementsReport($request),
            'goods_receipts' => $this->buildGoodsReceiptsReport($request),
            'goods_issues' => $this->buildGoodsIssuesReport($request),
            'first_aid_kits' => $this->buildFirstAidKitsReport($request),
            'patient_visits' => $this->buildPatientVisitsReport($request),
            'clinic_supplies_in' => $this->buildClinicSuppliesInReport($request),
            'clinic_supplies_out' => $this->buildClinicSuppliesOutReport($request),
            'clinic_supplies_stock' => $this->buildClinicSuppliesStockReport($request),
            'clinic_supplies_history' => $this->buildClinicSuppliesHistoryReport($request),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStocksReport(Request $request): array
    {
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $todayStr = today()->toDateString();
        $period = $this->resolveMonthPeriod($request);
        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->input('category_id');
        $stockStatus = (string) $request->input('stock_status', 'all');

        $stockSubquery = StockBalance::query()
            ->select('item_id', DB::raw('SUM(qty_on_hand) as total_stock'))
            ->where('warehouse_id', $warehouseId)
            ->groupBy('item_id');

        $batchSubquery = ItemBatch::query()
            ->select(
                'item_id',
                DB::raw("MIN(CASE WHEN status = 'active' AND expiry_date IS NOT NULL AND DATE(expiry_date) >= '{$todayStr}' THEN DATE(expiry_date) END) as nearest_expiry_date")
            )
            ->where('warehouse_id', $warehouseId)
            ->where('qty_remaining', '>', 0)
            ->groupBy('item_id');

        $query = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->select([
                'items.*',
                DB::raw('COALESCE(sb.total_stock, 0) as total_stock'),
                'ib.nearest_expiry_date',
            ])
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->leftJoinSub($batchSubquery, 'ib', 'ib.item_id', '=', 'items.id')
            ->with(['category:id,name', 'baseUnit:id,code']);

        if ($period !== null) {
            $monthInSubquery = GoodsReceiptItem::query()
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                ->where('goods_receipts.warehouse_id', $warehouseId)
                ->where('goods_receipts.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_receipts.receipt_date', '>=', $period['start_date'])
                ->whereDate('goods_receipts.receipt_date', '<=', $period['end_date'])
                ->select([
                    'goods_receipt_items.item_id',
                    DB::raw('COALESCE(SUM(goods_receipt_items.base_qty), 0) as month_in'),
                ])
                ->groupBy('goods_receipt_items.item_id');

            $monthOutSubquery = GoodsIssueItem::query()
                ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                ->where('goods_issues.warehouse_id', $warehouseId)
                ->where('goods_issues.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_issues.issue_date', '>=', $period['start_date'])
                ->whereDate('goods_issues.issue_date', '<=', $period['end_date'])
                ->select([
                    'goods_issue_items.item_id',
                    DB::raw('COALESCE(SUM(goods_issue_items.base_qty), 0) as month_out'),
                ])
                ->groupBy('goods_issue_items.item_id');

            $afterInSubquery = GoodsReceiptItem::query()
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                ->where('goods_receipts.warehouse_id', $warehouseId)
                ->where('goods_receipts.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_receipts.receipt_date', '>', $period['end_date'])
                ->select([
                    'goods_receipt_items.item_id',
                    DB::raw('COALESCE(SUM(goods_receipt_items.base_qty), 0) as after_in'),
                ])
                ->groupBy('goods_receipt_items.item_id');

            $afterOutSubquery = GoodsIssueItem::query()
                ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                ->where('goods_issues.warehouse_id', $warehouseId)
                ->where('goods_issues.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_issues.issue_date', '>', $period['end_date'])
                ->select([
                    'goods_issue_items.item_id',
                    DB::raw('COALESCE(SUM(goods_issue_items.base_qty), 0) as after_out'),
                ])
                ->groupBy('goods_issue_items.item_id');

            $query->addSelect([
                DB::raw('COALESCE(mi.month_in, 0) as month_in'),
                DB::raw('COALESCE(mo.month_out, 0) as month_out'),
                DB::raw('COALESCE(ai.after_in, 0) as after_in'),
                DB::raw('COALESCE(ao.after_out, 0) as after_out'),
            ])
                ->leftJoinSub($monthInSubquery, 'mi', 'mi.item_id', '=', 'items.id')
                ->leftJoinSub($monthOutSubquery, 'mo', 'mo.item_id', '=', 'items.id')
                ->leftJoinSub($afterInSubquery, 'ai', 'ai.item_id', '=', 'items.id')
                ->leftJoinSub($afterOutSubquery, 'ao', 'ao.item_id', '=', 'items.id');
        }

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern]);
            });
        }

        if ($categoryId !== null && $categoryId !== '' && is_numeric($categoryId)) {
            $query->where('items.category_id', (int) $categoryId);
        }

        if ($period === null) {
            match ($stockStatus) {
                'available' => $query->whereRaw('COALESCE(sb.total_stock, 0) > 0'),
                'low' => $query->whereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock'),
                'out_of_stock' => $query->whereRaw('COALESCE(sb.total_stock, 0) <= 0'),
                'needs_restock' => $query->where(function ($q): void {
                    $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                        ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
                }),
                default => null,
            };
        }

        $items = $query->orderBy('items.name')->get();

        if ($period !== null) {
            $isCurrentOrFutureMonth = $period['end']->gte(today());
            $computedItems = $items->map(function (Item $item) use ($isCurrentOrFutureMonth): array {
                $currentStock = (float) ($item->getAttribute('total_stock') ?? 0);
                $afterIn = (float) ($item->getAttribute('after_in') ?? 0);
                $afterOut = (float) ($item->getAttribute('after_out') ?? 0);
                $afterNet = $afterIn - $afterOut;
                $monthIn = (float) ($item->getAttribute('month_in') ?? 0);
                $monthOut = (float) ($item->getAttribute('month_out') ?? 0);
                $closingStock = $isCurrentOrFutureMonth ? $currentStock : max(0.0, $currentStock - $afterNet);
                $openingStock = max(0.0, $closingStock - $monthIn + $monthOut);

                return [
                    'item' => $item,
                    'opening' => $openingStock,
                    'in' => $monthIn,
                    'out' => $monthOut,
                    'closing' => $closingStock,
                    'min' => (float) $item->min_stock,
                ];
            })->filter(function (array $entry) use ($stockStatus): bool {
                $closing = $entry['closing'];
                $min = $entry['min'];

                return match ($stockStatus) {
                    'available' => $closing > 0,
                    'low' => $min > 0 && $closing > 0 && $closing <= $min,
                    'out_of_stock' => $closing <= 0,
                    'needs_restock' => $closing <= 0 || ($min > 0 && $closing <= $min),
                    default => true,
                };
            })->values();

            $lowCount = 0;
            $totalMonthIn = 0.0;
            $totalMonthOut = 0.0;

            $rows = $computedItems->map(function (array $entry, int $idx) use (&$lowCount, &$totalMonthIn, &$totalMonthOut): array {
                /** @var Item $item */
                $item = $entry['item'];
                $closing = $entry['closing'];
                $min = $entry['min'];
                $totalMonthIn += $entry['in'];
                $totalMonthOut += $entry['out'];

                if ($closing <= 0) {
                    $status = 'Habis';
                    $lowCount++;
                } elseif ($min > 0 && $closing <= $min) {
                    $status = 'Menipis';
                    $lowCount++;
                } else {
                    $status = 'Aman';
                }

                return [
                    $idx + 1,
                    $item->sku,
                    $item->name,
                    $item->category?->name ?? '-',
                    $this->formatNumber($entry['opening']),
                    $this->formatNumber($entry['in']),
                    $this->formatNumber($entry['out']),
                    $this->formatNumber($closing),
                    $this->formatNumber($min),
                    $item->baseUnit?->code ?? '-',
                    $this->formatDate($item->getAttribute('nearest_expiry_date')),
                    $status,
                ];
            })->all();

            return [
                'report_type' => 'stocks',
                'title' => 'Laporan Daftar Stok Obat & Alkes',
                'subtitle' => ($warehouse ? "Gudang: {$warehouse->name}" : 'Seluruh stok klinik aktif')." • Rekap stok awal, masuk, keluar, dan stok akhir bulan {$period['label']}",
                'period_label' => $period['label'],
                'file_prefix' => $this->appendPeriodToPrefix('laporan-stok-klinik', $period),
                'orientation' => 'landscape',
                'summary' => [
                    ['label' => 'Total Jenis Barang', 'value' => (string) $computedItems->count()],
                    ['label' => 'Total Masuk', 'value' => '+'.$this->formatNumber($totalMonthIn)],
                    ['label' => 'Total Keluar', 'value' => '-'.$this->formatNumber($totalMonthOut)],
                    ['label' => 'Habis / Menipis', 'value' => (string) $lowCount],
                ],
                'sheets' => [
                    [
                        'name' => 'Daftar Stok',
                        'title' => "Rekap Stok Obat & Alkes ({$period['label']})",
                        'columns' => ['No', 'Kode', 'Nama Barang', 'Kategori', 'Stok Awal', 'Masuk', 'Keluar', 'Stok Akhir', 'Stok Min', 'Satuan', 'Exp Terdekat', 'Status'],
                        'rows' => $rows,
                    ],
                ],
            ];
        }

        $lowCount = 0;
        $totalUnits = 0.0;

        $rows = $items->values()->map(function (Item $item, int $idx) use (&$lowCount, &$totalUnits): array {
            $total = (float) ($item->getAttribute('total_stock') ?? 0);
            $min = (float) $item->min_stock;
            $totalUnits += $total;

            if ($total <= 0) {
                $status = 'Habis';
                $lowCount++;
            } elseif ($min > 0 && $total <= $min) {
                $status = 'Menipis';
                $lowCount++;
            } else {
                $status = 'Aman';
            }

            return [
                $idx + 1,
                $item->sku,
                $item->name,
                $item->category?->name ?? '-',
                $this->formatNumber($total),
                $this->formatNumber($min),
                $item->baseUnit?->code ?? '-',
                $this->formatDate($item->getAttribute('nearest_expiry_date')),
                $status,
            ];
        })->all();

        return [
            'report_type' => 'stocks',
            'title' => 'Laporan Daftar Stok Obat & Alkes',
            'subtitle' => $warehouse ? "Gudang: {$warehouse->name}" : 'Seluruh stok klinik aktif',
            'period_label' => null,
            'file_prefix' => 'laporan-stok-klinik',
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Total Jenis Barang', 'value' => (string) $items->count()],
                ['label' => 'Total Unit Stok', 'value' => $this->formatNumber($totalUnits)],
                ['label' => 'Habis / Menipis', 'value' => (string) $lowCount],
            ],
            'sheets' => [
                [
                    'name' => 'Daftar Stok',
                    'title' => 'Daftar Stok Obat & Alkes',
                    'columns' => ['No', 'Kode', 'Nama Barang', 'Kategori', 'Stok Tersedia', 'Stok Min', 'Satuan', 'Exp Terdekat', 'Status'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLowStockReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;

        $stockSubquery = StockBalance::query()
            ->select('item_id', DB::raw('SUM(qty_on_hand) as total_stock'))
            ->where('warehouse_id', $warehouseId)
            ->groupBy('item_id');

        $items = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->select('items.*', DB::raw('COALESCE(sb.total_stock, 0) as total_stock'))
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->with(['category:id,name', 'baseUnit:id,code'])
            ->where(function ($q): void {
                $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                    ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
            })
            ->orderByRaw('COALESCE(sb.total_stock, 0) ASC')
            ->orderBy('items.name')
            ->get();

        $rows = $items->values()->map(function (Item $item, int $idx): array {
            $total = (float) ($item->getAttribute('total_stock') ?? 0);
            $min = (float) $item->min_stock;
            $max = $item->max_stock !== null ? (float) $item->max_stock : null;
            $target = $max !== null && $max > $min ? $max : max($min * 2, 10);
            $suggested = max(1, ceil($target - $total));

            return [
                $idx + 1,
                $item->name,
                $item->category?->name ?? '-',
                $this->formatNumber($total),
                $this->formatNumber($min),
                $this->formatNumber($suggested),
                $item->baseUnit?->code ?? '-',
                $total <= 0 ? 'Habis' : 'Menipis',
            ];
        })->all();

        $subtitle = 'Barang yang habis atau berada di bawah stok minimum klinik';
        if ($period !== null) {
            $subtitle .= ' (posisi stok saat ini)';
        }

        return [
            'report_type' => 'low_stock',
            'title' => 'Daftar Pengambilan Stok ke Gudang / Pengadaan',
            'subtitle' => $subtitle,
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('daftar-ambil-stok', $period),
            'orientation' => 'portrait',
            'summary' => [
                ['label' => 'Total Item Perlu Diambil', 'value' => (string) $items->count()],
                ['label' => 'Status Habis', 'value' => (string) $items->filter(fn (Item $i) => (float) $i->getAttribute('total_stock') <= 0)->count()],
                ['label' => 'Status Menipis', 'value' => (string) $items->filter(fn (Item $i) => (float) $i->getAttribute('total_stock') > 0)->count()],
            ],
            'sheets' => [
                [
                    'name' => 'Perlu Diambil',
                    'title' => 'Daftar Obat & Alkes yang Perlu Diambil',
                    'columns' => ['No', 'Nama Barang', 'Kategori', 'Sisa Stok', 'Stok Min', 'Saran Ambil', 'Satuan', 'Status'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildExpiryReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $settings = SystemSetting::allCached();
        $criticalDays = (int) ($settings['expiry_critical_days'] ?? 30);
        $warningDays = (int) ($settings['expiry_warning_days'] ?? 60);
        $warningEndStr = today()->addDays($warningDays)->toDateString();

        $query = ItemBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('qty_remaining', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereHas('item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value));

        if ($period !== null) {
            $query->whereDate('expiry_date', '>=', $period['start_date'])
                ->whereDate('expiry_date', '<=', $period['end_date']);
        } else {
            $query->where(function ($q) use ($warningEndStr): void {
                $q->whereRaw('DATE(expiry_date) <= ?', [$warningEndStr])
                    ->orWhere('status', BatchStatus::EXPIRED->value);
            });
        }

        $batches = $query
            ->with(['item:id,sku,name,base_unit_id', 'item.baseUnit:id,code'])
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->get();

        $expiredCount = 0;
        $rows = $batches->values()->map(function (ItemBatch $batch, int $idx) use ($criticalDays, &$expiredCount): array {
            $days = $batch->expiry_date
                ? (int) today()->diffInDays($batch->expiry_date, false)
                : 0;

            if ($days < 0 || $batch->status === BatchStatus::EXPIRED) {
                $status = 'Kadaluarsa';
                $daysText = 'Lewat '.abs($days).' hari';
                $expiredCount++;
            } elseif ($days <= $criticalDays) {
                $status = 'Kritis';
                $daysText = $days === 0 ? 'Hari ini' : "{$days} hari lagi";
            } else {
                $status = 'Segera Kadaluarsa';
                $daysText = "{$days} hari lagi";
            }

            return [
                $idx + 1,
                $batch->item?->name ?? 'Barang',
                $this->formatDate($batch->expiry_date),
                $daysText,
                $this->formatNumber((float) $batch->qty_remaining),
                $batch->item?->baseUnit?->code ?? '-',
                $status,
            ];
        })->all();

        $subtitle = $period !== null
            ? "Menampilkan stok yang memiliki tanggal kadaluarsa pada bulan {$period['label']}"
            : "Menampilkan stok kadaluarsa dan yang akan kadaluarsa dalam {$warningDays} hari ke depan";

        return [
            'report_type' => 'expiry',
            'title' => 'Laporan Peringatan Kadaluarsa',
            'subtitle' => $subtitle,
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-kadaluarsa', $period),
            'orientation' => 'portrait',
            'summary' => [
                ['label' => 'Total Catatan', 'value' => (string) $batches->count()],
                ['label' => 'Sudah Kadaluarsa', 'value' => (string) $expiredCount],
                ['label' => 'Segera Kadaluarsa', 'value' => (string) ($batches->count() - $expiredCount)],
            ],
            'sheets' => [
                [
                    'name' => 'Kadaluarsa',
                    'title' => 'Daftar Barang Kadaluarsa & Mendekati Kadaluarsa',
                    'columns' => ['No', 'Nama Barang', 'Tgl Kadaluarsa', 'Sisa Hari', 'Jumlah', 'Satuan', 'Status'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMovementsReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $search = trim((string) $request->input('search', ''));

        $query = StockMovement::query()
            ->where('stock_movements.warehouse_id', $warehouseId)
            ->join('items', 'items.id', '=', 'stock_movements.item_id')
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->select('stock_movements.*')
            ->with(['item:id,name,base_unit_id', 'item.baseUnit:id,code', 'creator:id,name']);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(items.name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(stock_movements.reference_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(stock_movements.notes, '')) LIKE ?", [$pattern]);
            });
        }

        if ($dateFrom !== '') {
            $query->whereDate('stock_movements.moved_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('stock_movements.moved_at', '<=', $dateTo);
        }

        $query->orderByDesc('stock_movements.moved_at')
            ->orderByDesc('stock_movements.id');

        if ($period === null && $dateFrom === '' && $dateTo === '') {
            $query->limit(500);
        }

        $movements = $query->get();

        $totalIn = 0.0;
        $totalOut = 0.0;
        $rows = $movements->values()->map(function (StockMovement $m, int $idx) use (&$totalIn, &$totalOut): array {
            $change = (float) $m->qty_change;
            if ($change > 0) {
                $totalIn += $change;
            } else {
                $totalOut += abs($change);
            }

            return [
                $idx + 1,
                $m->moved_at ? $m->moved_at->copy()->locale('id')->translatedFormat('d M Y H:i') : '-',
                $m->reference_number,
                $m->item?->name ?? 'Barang',
                $m->movement_type->label(),
                ($change > 0 ? '+' : '').$this->formatNumber($change),
                $this->formatNumber((float) $m->qty_after),
                $m->item?->baseUnit?->code ?? '-',
                $m->creator?->name ?? 'Sistem',
                $m->notes ?: '-',
            ];
        })->all();

        $subtitle = ($period !== null || $dateFrom !== '' || $dateTo !== '')
            ? 'Seluruh pergerakan stok pada periode terpilih (masuk, keluar, isi ulang P3K, pembatalan)'
            : 'Maksimal 500 pergerakan stok terbaru (masuk, keluar, isi ulang P3K, pembatalan)';

        return [
            'report_type' => 'movements',
            'title' => 'Laporan Riwayat Mutasi Stok',
            'subtitle' => $subtitle,
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('riwayat-mutasi-stok', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Total Baris Mutasi', 'value' => (string) $movements->count()],
                ['label' => 'Total Masuk', 'value' => '+'.$this->formatNumber($totalIn)],
                ['label' => 'Total Keluar', 'value' => '-'.$this->formatNumber($totalOut)],
            ],
            'sheets' => [
                [
                    'name' => 'Riwayat Mutasi',
                    'title' => 'Riwayat Pergerakan Stok Klinik',
                    'columns' => ['No', 'Waktu', 'No. Dokumen', 'Nama Barang', 'Jenis', 'Perubahan', 'Sisa Akhir', 'Satuan', 'Petugas', 'Catatan'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGoodsReceiptsReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');

        $query = GoodsReceipt::query()
            ->where('warehouse_id', $warehouseId)
            ->whereHas('items.item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
            ->with([
                'supplier:id,name',
                'creator:id,name',
                'items' => fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value)),
                'items.item:id,name,base_unit_id',
                'items.item.baseUnit:id,code',
                'items.inputUnit:id,code',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(receipt_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(source_name, '')) LIKE ?", [$pattern])
                    ->orWhereHas('supplier', fn ($sq) => $sq->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            });
        }

        if ($status !== 'all' && DocumentStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }
        if ($dateFrom !== '') {
            $query->whereDate('receipt_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('receipt_date', '<=', $dateTo);
        }

        $receipts = $query
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $counter = 1;
        $totalUnits = 0.0;

        foreach ($receipts as $receipt) {
            $statusLabel = match ($receipt->status) {
                DocumentStatus::POSTED => 'Masuk',
                DocumentStatus::REVERSED => 'Dibatalkan',
                DocumentStatus::DRAFT => 'Draft',
                default => $receipt->status->label(),
            };
            $source = $receipt->source_name ?: ($receipt->supplier?->name ?? 'Gudang Umum');

            foreach ($receipt->items as $line) {
                $qty = (float) $line->base_qty;
                if ($receipt->status === DocumentStatus::POSTED) {
                    $totalUnits += $qty;
                }
                $rows[] = [
                    $counter++,
                    $this->formatDate($receipt->receipt_date),
                    $receipt->receipt_number,
                    $source,
                    $line->item?->name ?? 'Barang',
                    $this->formatNumber($qty),
                    $line->item?->baseUnit?->code ?? '-',
                    $this->formatDate($line->expiry_date),
                    $statusLabel,
                    $receipt->creator?->name ?? '-',
                    $receipt->notes ?: '-',
                ];
            }
        }

        return [
            'report_type' => 'goods_receipts',
            'title' => 'Laporan Pengambilan Stok (Gudang / Pengadaan)',
            'subtitle' => 'Riwayat obat, BMHP, dan alat kesehatan yang diambil perawat untuk stok klinik',
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-ambil-stok', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Jumlah Catatan', 'value' => (string) $receipts->count()],
                ['label' => 'Total Baris Barang', 'value' => (string) count($rows)],
                ['label' => 'Total Unit Masuk', 'value' => $this->formatNumber($totalUnits)],
            ],
            'sheets' => [
                [
                    'name' => 'Ambil Stok',
                    'title' => 'Riwayat Ambil Stok Klinik',
                    'columns' => ['No', 'Tanggal', 'No. Catatan', 'Diambil Dari', 'Nama Barang', 'Jumlah', 'Satuan', 'Tgl Kadaluarsa', 'Status', 'Petugas', 'Catatan'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGoodsIssuesReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $search = trim((string) $request->input('search', ''));
        $issueType = (string) $request->input('issue_type', '');
        $status = (string) $request->input('status', 'all');

        $query = GoodsIssue::query()
            ->where('warehouse_id', $warehouseId)
            ->whereHas('items.item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
            ->with([
                'creator:id,name',
                'firstAidKit:id,name',
                'items' => fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value)),
                'items.item:id,name,base_unit_id',
                'items.item.baseUnit:id,code',
                'items.inputUnit:id,code',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(issue_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(recipient_unit, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(reference_code, '')) LIKE ?", [$pattern]);
            });
        }

        if ($issueType !== '' && IssueType::tryFrom($issueType) !== null) {
            $query->where('issue_type', $issueType);
        }
        if ($status !== 'all' && DocumentStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }
        if ($dateFrom !== '') {
            $query->whereDate('issue_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('issue_date', '<=', $dateTo);
        }

        $issues = $query
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $counter = 1;
        $totalUnits = 0.0;

        foreach ($issues as $issue) {
            $statusLabel = match ($issue->status) {
                DocumentStatus::POSTED => 'Tercatat',
                DocumentStatus::REVERSED => 'Dibatalkan',
                DocumentStatus::DRAFT => 'Draft',
                default => $issue->status->label(),
            };
            $destination = $issue->recipient_unit ?: ($issue->firstAidKit?->name ?? '-');

            foreach ($issue->items as $line) {
                $qty = (float) $line->base_qty;
                if ($issue->status === DocumentStatus::POSTED) {
                    $totalUnits += $qty;
                }
                $rows[] = [
                    $counter++,
                    $this->formatDate($issue->issue_date),
                    $issue->issue_number,
                    $issue->issue_type->label(),
                    $destination,
                    $line->item?->name ?? 'Barang',
                    $this->formatNumber($qty),
                    $line->item?->baseUnit?->code ?? '-',
                    $statusLabel,
                    $issue->creator?->name ?? '-',
                    $issue->notes ?: '-',
                ];
            }
        }

        return [
            'report_type' => 'goods_issues',
            'title' => 'Laporan Pemakaian Obat & Alkes',
            'subtitle' => 'Termasuk pemakaian pasien, isi ulang Kotak P3K, barang rusak, dan buang kadaluarsa',
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-pemakaian-klinik', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Jumlah Catatan', 'value' => (string) $issues->count()],
                ['label' => 'Total Baris Barang', 'value' => (string) count($rows)],
                ['label' => 'Total Unit Keluar', 'value' => $this->formatNumber($totalUnits)],
            ],
            'sheets' => [
                [
                    'name' => 'Pemakaian Obat',
                    'title' => 'Riwayat Pemakaian Obat & Alkes',
                    'columns' => ['No', 'Tanggal', 'No. Catatan', 'Keperluan', 'Tujuan / Keterangan', 'Nama Barang', 'Jumlah', 'Satuan', 'Status', 'Petugas', 'Catatan'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFirstAidKitsReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        $kitId = $request->input('kit_id');
        $search = trim((string) $request->input('search', ''));
        $statusFilter = (string) $request->input('status', 'all');
        $showInactive = $request->boolean('show_inactive');

        $query = FirstAidKit::query()
            ->with([
                'lastChecker:id,name',
                'items.item:id,name,base_unit_id',
                'items.item.baseUnit:id,code',
                'inspections' => function ($q) use ($period): void {
                    $q->with('inspector:id,name')
                        ->orderByDesc('inspected_at')
                        ->orderByDesc('id');
                    if ($period !== null) {
                        $q->whereDate('inspected_at', '>=', $period['start_date'])
                            ->whereDate('inspected_at', '<=', $period['end_date']);
                    } else {
                        $q->limit(30);
                    }
                },
                'refills' => function ($q) use ($period): void {
                    $q->with([
                        'refiller:id,name',
                        'goodsIssue:id,issue_number',
                        'goodsIssue.items.item:id,name,base_unit_id',
                        'goodsIssue.items.item.baseUnit:id,code',
                    ])
                        ->orderByDesc('refilled_at')
                        ->orderByDesc('id');
                    if ($period !== null) {
                        $q->whereDate('refilled_at', '>=', $period['start_date'])
                            ->whereDate('refilled_at', '<=', $period['end_date']);
                    } else {
                        $q->limit(30);
                    }
                },
            ])
            ->orderBy('code');

        $singleKit = null;
        if ($kitId !== null && $kitId !== '' && is_numeric($kitId)) {
            $singleKit = $query->whereKey((int) $kitId)->firstOrFail();
            $kits = collect([$singleKit]);
        } else {
            $kits = $query->get()
                ->when(! $showInactive, fn ($c) => $c->where('is_active', true))
                ->when($search !== '', function ($c) use ($search) {
                    $needle = mb_strtolower($search);

                    return $c->filter(fn (FirstAidKit $k) => str_contains(mb_strtolower($k->code), $needle)
                        || str_contains(mb_strtolower($k->name), $needle)
                        || str_contains(mb_strtolower($k->location), $needle)
                        || str_contains(mb_strtolower((string) $k->pic_name), $needle));
                })
                ->when($statusFilter === 'needs_check', fn ($c) => $c->filter(fn (FirstAidKit $k) => $k->isOverdueForCheck()))
                ->when($statusFilter === 'needs_refill', fn ($c) => $c->filter(fn (FirstAidKit $k) => $k->needsRefill() || $k->last_condition === 'damaged'))
                ->when($statusFilter === 'good', fn ($c) => $c->filter(fn (FirstAidKit $k) => ! $k->isOverdueForCheck() && ! $k->needsRefill() && $k->last_condition === 'good'))
                ->values();
        }

        $kitRows = [];
        $itemRows = [];
        $historyRows = [];
        $needsCheckCount = 0;
        $needsRefillCount = 0;

        foreach ($kits as $idx => $kit) {
            $shortageCount = $kit->items->filter(
                fn (FirstAidKitItem $line): bool => (float) $line->current_qty < (float) $line->standard_qty
            )->count();
            $isOverdue = $kit->isOverdueForCheck();
            if ($isOverdue) {
                $needsCheckCount++;
            }
            if ($shortageCount > 0 || $kit->last_condition === 'needs_refill' || $kit->last_condition === 'damaged') {
                $needsRefillCount++;
            }

            $statusLabel = ! $kit->is_active
                ? 'Nonaktif'
                : ($kit->last_condition === 'damaged'
                    ? 'Kotak Rusak'
                    : ($shortageCount > 0 ? "Perlu Isi Ulang ({$shortageCount})" : ($isOverdue ? 'Waktunya Cek' : 'Lengkap & Aman')));

            $kitRows[] = [
                $idx + 1,
                $kit->code,
                $kit->name,
                $kit->location,
                $kit->pic_name ?: '-',
                'Tipe '.$kit->kit_type,
                $this->formatDate($kit->last_checked_at),
                $kit->lastChecker?->name ?? '-',
                $statusLabel,
            ];

            foreach ($kit->items as $line) {
                $std = (float) $line->standard_qty;
                $cur = (float) $line->current_qty;
                $shortage = max(0, $std - $cur);
                $itemRows[] = [
                    $kit->code,
                    $kit->name,
                    $line->item?->name ?? 'Barang',
                    $this->formatNumber($std),
                    $this->formatNumber($cur),
                    $this->formatNumber($shortage),
                    $line->item?->baseUnit?->code ?? '-',
                    $shortage > 0 ? 'Kurang' : 'Cukup',
                ];
            }

            foreach ($kit->inspections as $insp) {
                $cond = match ($insp->box_condition) {
                    'damaged' => 'Kotak Rusak',
                    'needs_refill' => 'Perlu Isi Ulang',
                    default => 'Lengkap',
                };
                $historyRows[] = [
                    'sort_date' => $insp->inspected_at?->toDateString() ?? '',
                    'row' => [
                        $this->formatDate($insp->inspected_at),
                        $kit->code.' - '.$kit->name,
                        'Cek Rutin',
                        $insp->inspector?->name ?? '-',
                        'Segel: '.($insp->seal_intact ? 'Utuh' : 'Rusak')." • Status: {$cond}",
                        $insp->notes ?: '-',
                    ],
                ];
            }

            foreach ($kit->refills as $refill) {
                $summaryItems = $refill->goodsIssue?->items
                    ->map(fn ($gi) => ($gi->item?->name ?? 'Barang').' (+'.$this->formatNumber((float) $gi->base_qty).' '.($gi->item?->baseUnit?->code ?? '').')')
                    ->implode(', ') ?? '-';
                $historyRows[] = [
                    'sort_date' => $refill->refilled_at?->toDateString() ?? '',
                    'row' => [
                        $this->formatDate($refill->refilled_at),
                        $kit->code.' - '.$kit->name,
                        'Isi Ulang',
                        $refill->refiller?->name ?? '-',
                        ($refill->goodsIssue?->issue_number ? $refill->goodsIssue->issue_number.': ' : '').$summaryItems,
                        $refill->notes ?: '-',
                    ],
                ];
            }
        }

        usort($historyRows, fn (array $a, array $b) => strcmp($b['sort_date'], $a['sort_date']));
        $sortedHistoryRows = array_map(fn (array $entry) => $entry['row'], $historyRows);

        if ($singleKit) {
            $subtitle = "Lokasi: {$singleKit->location} • PIC: ".($singleKit->pic_name ?: '-').' • Cek terakhir: '.$this->formatDate($singleKit->last_checked_at);
            if ($period !== null) {
                $subtitle .= " • Riwayat cek & isi ulang bulan {$period['label']}";
            }

            return [
                'report_type' => 'first_aid_kits',
                'title' => "Laporan Kotak P3K: {$singleKit->name} ({$singleKit->code})",
                'subtitle' => $subtitle,
                'period_label' => $period['label'] ?? null,
                'file_prefix' => $this->appendPeriodToPrefix('laporan-p3k-'.strtolower($singleKit->code), $period),
                'orientation' => 'portrait',
                'summary' => [
                    ['label' => 'Jumlah Jenis Isi', 'value' => (string) $singleKit->items->count()],
                    ['label' => 'Item Kurang', 'value' => (string) $singleKit->items->filter(fn ($l) => (float) $l->current_qty < (float) $l->standard_qty)->count()],
                    ['label' => 'Riwayat Cek/Isi', 'value' => (string) count($sortedHistoryRows)],
                ],
                'sheets' => [
                    [
                        'name' => 'Rincian Isi Kotak',
                        'title' => 'Rincian Isi Kotak P3K Saat Ini',
                        'columns' => ['Kode', 'Kotak P3K', 'Nama Barang', 'Standar', 'Saat Ini', 'Kekurangan', 'Satuan', 'Status'],
                        'rows' => $itemRows,
                    ],
                    [
                        'name' => 'Riwayat Cek & Isi Ulang',
                        'title' => 'Riwayat Cek Rutin & Isi Ulang',
                        'columns' => ['Tanggal', 'Kotak P3K', 'Aktivitas', 'Petugas', 'Ringkasan', 'Catatan'],
                        'rows' => $sortedHistoryRows,
                    ],
                ],
            ];
        }

        $allKitsSubtitle = 'Kondisi kotak P3K per area, rincian isi standar, dan riwayat pengecekan / isi ulang';
        if ($period !== null) {
            $allKitsSubtitle .= " (riwayat cek & isi ulang difilter bulan {$period['label']})";
        }

        return [
            'report_type' => 'first_aid_kits',
            'title' => 'Laporan Kotak P3K Pabrik (K3)',
            'subtitle' => $allKitsSubtitle,
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-kotak-p3k', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Total Kotak P3K', 'value' => (string) $kits->count()],
                ['label' => 'Waktunya Cek', 'value' => (string) $needsCheckCount],
                ['label' => 'Perlu Isi Ulang / Rusak', 'value' => (string) $needsRefillCount],
            ],
            'sheets' => [
                [
                    'name' => 'Daftar Kotak P3K',
                    'title' => 'Daftar Kotak P3K Area Pabrik',
                    'columns' => ['No', 'Kode', 'Nama Kotak', 'Lokasi Area', 'PIC', 'Tipe', 'Cek Terakhir', 'Dicek Oleh', 'Status'],
                    'rows' => $kitRows,
                ],
                [
                    'name' => 'Rincian Isi Kotak',
                    'title' => 'Rincian Isi Standar vs Aktual',
                    'columns' => ['Kode', 'Kotak P3K', 'Nama Barang', 'Standar', 'Saat Ini', 'Kekurangan', 'Satuan', 'Status'],
                    'rows' => $itemRows,
                ],
                [
                    'name' => 'Riwayat Cek & Isi Ulang',
                    'title' => 'Riwayat Cek Rutin & Isi Ulang',
                    'columns' => ['Tanggal', 'Kotak P3K', 'Aktivitas', 'Petugas', 'Ringkasan', 'Catatan'],
                    'rows' => $sortedHistoryRows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPatientVisitsReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $search = trim((string) $request->input('search', ''));
        $department = trim((string) $request->input('department', ''));

        $query = PatientVisit::query()
            ->with([
                'handler:id,name',
                'items.item:id,name,base_unit_id',
                'items.item.baseUnit:id,code',
                'items.inputUnit:id,code',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(visit_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(employee_name) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(employee_id_number, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(department, '')) LIKE ?", [$pattern])
                    ->orWhereRaw('LOWER(complaint) LIKE ?', [$pattern]);
            });
        }

        if ($department !== '') {
            $query->where('department', $department);
        }
        if ($dateFrom !== '') {
            $query->whereDate('visit_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('visit_date', '<=', $dateTo);
        }

        $visits = $query
            ->orderBy('visit_date')
            ->orderByRaw("CASE WHEN check_in_time IS NULL OR check_in_time = '' THEN 1 ELSE 0 END")
            ->orderBy('check_in_time')
            ->orderBy('id')
            ->get();

        $withMedicine = 0;
        $rows = $visits->values()->map(function (PatientVisit $v, int $idx) use (&$withMedicine): array {
            if ($v->items->isNotEmpty()) {
                $withMedicine++;
            }

            $medicineText = $v->items->isNotEmpty()
                ? $v->items->map(function ($line): string {
                    $displayQty = $line->input_qty !== null ? (float) $line->input_qty : (float) $line->qty;
                    $displayUnit = $line->inputUnit?->code ?? $line->item?->baseUnit?->code ?? '';
                    $base = ($line->item?->name ?? 'Barang').' ('.$this->formatNumber($displayQty).' '.$displayUnit.')';

                    return $line->dosage_notes ? "{$base} - {$line->dosage_notes}" : $base;
                })->implode('; ')
                : '-';

            return [
                $idx + 1,
                $this->formatDate($v->visit_date),
                $v->check_in_time ?: '-',
                $v->check_out_time ?: '-',
                $v->visit_number,
                $v->employee_name,
                $v->employee_id_number ?: '-',
                $v->department ?: '-',
                $v->complaint,
                $medicineText,
                $v->treatment_notes ?: '-',
                $v->handler?->name ?? '-',
            ];
        })->all();

        return [
            'report_type' => 'patient_visits',
            'title' => 'Laporan Kunjungan Karyawan Sakit (Klinik)',
            'subtitle' => 'Rekap keluhan karyawan dan obat yang diberikan oleh perawat klinik',
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-kunjungan-pasien', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Total Kunjungan', 'value' => (string) $visits->count()],
                ['label' => 'Diberi Obat', 'value' => (string) $withMedicine],
                ['label' => 'Tanpa Obat', 'value' => (string) ($visits->count() - $withMedicine)],
            ],
            'sheets' => [
                [
                    'name' => 'Kunjungan Pasien',
                    'title' => 'Rekap Kunjungan Pasien Klinik',
                    'columns' => ['No', 'Tanggal', 'Jam Masuk', 'Jam Keluar', 'No. Catatan', 'Nama Karyawan', 'NIK', 'Bagian', 'Keluhan', 'Obat Diberikan', 'Tindakan / Catatan', 'Petugas'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClinicSuppliesInReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');

        $query = GoodsReceipt::query()
            ->where('warehouse_id', $warehouseId)
            ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
            ->with([
                'supplier:id,name',
                'creator:id,name',
                'items' => fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_type', ItemType::CLINIC_SUPPLY->value)),
                'items.item:id,name,item_type,base_unit_id',
                'items.item.baseUnit:id,code',
                'items.inputUnit:id,code',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(receipt_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(source_name, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(notes, '')) LIKE ?", [$pattern])
                    ->orWhereHas('items.item', fn ($iq) => $iq->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            });
        }

        if ($status !== 'all' && DocumentStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }
        if ($dateFrom !== '') {
            $query->whereDate('receipt_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('receipt_date', '<=', $dateTo);
        }

        $receipts = $query
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $counter = 1;
        $totalUnits = 0.0;

        foreach ($receipts as $receipt) {
            $statusLabel = match ($receipt->status) {
                DocumentStatus::POSTED => 'Masuk',
                DocumentStatus::REVERSED => 'Dibatalkan',
                DocumentStatus::DRAFT => 'Draft',
                default => $receipt->status->label(),
            };
            $source = $receipt->source_name ?: ($receipt->supplier?->name ?? 'Gudang Umum');

            foreach ($receipt->items as $line) {
                $qty = (float) $line->base_qty;
                if ($receipt->status === DocumentStatus::POSTED) {
                    $totalUnits += $qty;
                }
                $rows[] = [
                    $counter++,
                    $this->formatDate($receipt->receipt_date),
                    $receipt->receipt_number,
                    $source,
                    $line->item?->name ?? 'Barang',
                    $this->formatNumber($qty),
                    $line->item?->baseUnit?->code ?? '-',
                    $this->formatDate($line->expiry_date),
                    $statusLabel,
                    $receipt->creator?->name ?? '-',
                    $receipt->notes ?: '-',
                ];
            }
        }

        return [
            'report_type' => 'clinic_supplies_in',
            'title' => 'Laporan Barang Masuk Klinik',
            'subtitle' => 'Riwayat barang penunjang klinik yang masuk ke stok klinik',
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-barang-klinik-masuk', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Jumlah Catatan', 'value' => (string) $receipts->count()],
                ['label' => 'Total Baris Barang', 'value' => (string) count($rows)],
                ['label' => 'Total Unit Masuk', 'value' => $this->formatNumber($totalUnits)],
            ],
            'sheets' => [
                [
                    'name' => 'Barang Masuk Klinik',
                    'title' => 'Riwayat Barang Masuk Klinik',
                    'columns' => ['No', 'Tanggal', 'No. Catatan', 'Asal / Sumber', 'Nama Barang', 'Jumlah', 'Satuan', 'Tgl Kadaluarsa', 'Status', 'Petugas', 'Catatan'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClinicSuppliesOutReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $search = trim((string) $request->input('search', ''));
        $issueType = (string) $request->input('issue_type', '');
        $status = (string) $request->input('status', 'all');

        $query = GoodsIssue::query()
            ->where('warehouse_id', $warehouseId)
            ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
            ->with([
                'creator:id,name',
                'firstAidKit:id,name',
                'items' => fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_type', ItemType::CLINIC_SUPPLY->value)),
                'items.item:id,name,item_type,base_unit_id',
                'items.item.baseUnit:id,code',
                'items.inputUnit:id,code',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(issue_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(recipient_unit, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(notes, '')) LIKE ?", [$pattern])
                    ->orWhereHas('items.item', fn ($iq) => $iq->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            });
        }

        if ($issueType !== '' && IssueType::tryFrom($issueType) !== null) {
            $query->where('issue_type', $issueType);
        }
        if ($status !== 'all' && DocumentStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }
        if ($dateFrom !== '') {
            $query->whereDate('issue_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('issue_date', '<=', $dateTo);
        }

        $issues = $query
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $counter = 1;
        $totalUnits = 0.0;

        foreach ($issues as $issue) {
            $statusLabel = match ($issue->status) {
                DocumentStatus::POSTED => 'Tercatat',
                DocumentStatus::REVERSED => 'Dibatalkan',
                DocumentStatus::DRAFT => 'Draft',
                default => $issue->status->label(),
            };
            $destination = $issue->recipient_unit ?: ($issue->firstAidKit?->name ?? '-');

            foreach ($issue->items as $line) {
                $qty = (float) $line->base_qty;
                if ($issue->status === DocumentStatus::POSTED) {
                    $totalUnits += $qty;
                }
                $rows[] = [
                    $counter++,
                    $this->formatDate($issue->issue_date),
                    $issue->issue_number,
                    $issue->issue_type->label(),
                    $destination,
                    $line->item?->name ?? 'Barang',
                    $this->formatNumber($qty),
                    $line->item?->baseUnit?->code ?? '-',
                    $statusLabel,
                    $issue->creator?->name ?? '-',
                    $issue->notes ?: '-',
                ];
            }
        }

        return [
            'report_type' => 'clinic_supplies_out',
            'title' => 'Laporan Barang Keluar Klinik',
            'subtitle' => 'Riwayat pemakaian, distribusi, dan barang rusak untuk barang penunjang klinik',
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('laporan-barang-klinik-keluar', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Jumlah Catatan', 'value' => (string) $issues->count()],
                ['label' => 'Total Baris Barang', 'value' => (string) count($rows)],
                ['label' => 'Total Unit Keluar', 'value' => $this->formatNumber($totalUnits)],
            ],
            'sheets' => [
                [
                    'name' => 'Barang Keluar Klinik',
                    'title' => 'Riwayat Barang Keluar Klinik',
                    'columns' => ['No', 'Tanggal', 'No. Catatan', 'Keperluan', 'Tujuan / Keterangan', 'Nama Barang', 'Jumlah', 'Satuan', 'Status', 'Petugas', 'Catatan'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClinicSuppliesStockReport(Request $request): array
    {
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $period = $this->resolveMonthPeriod($request);
        $search = trim((string) $request->input('search', ''));
        $stockStatus = (string) $request->input('stock_status', 'all');

        $stockSubquery = StockBalance::query()
            ->select('item_id', DB::raw('SUM(qty_on_hand) as total_stock'))
            ->where('warehouse_id', $warehouseId)
            ->groupBy('item_id');

        $query = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', ItemType::CLINIC_SUPPLY->value)
            ->select([
                'items.*',
                DB::raw('COALESCE(sb.total_stock, 0) as total_stock'),
            ])
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->with(['category:id,name', 'baseUnit:id,code']);

        if ($period !== null) {
            $monthInSubquery = GoodsReceiptItem::query()
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                ->where('goods_receipts.warehouse_id', $warehouseId)
                ->where('goods_receipts.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_receipts.receipt_date', '>=', $period['start_date'])
                ->whereDate('goods_receipts.receipt_date', '<=', $period['end_date'])
                ->select([
                    'goods_receipt_items.item_id',
                    DB::raw('COALESCE(SUM(goods_receipt_items.base_qty), 0) as month_in'),
                ])
                ->groupBy('goods_receipt_items.item_id');

            $monthOutSubquery = GoodsIssueItem::query()
                ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                ->where('goods_issues.warehouse_id', $warehouseId)
                ->where('goods_issues.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_issues.issue_date', '>=', $period['start_date'])
                ->whereDate('goods_issues.issue_date', '<=', $period['end_date'])
                ->select([
                    'goods_issue_items.item_id',
                    DB::raw('COALESCE(SUM(goods_issue_items.base_qty), 0) as month_out'),
                ])
                ->groupBy('goods_issue_items.item_id');

            $afterInSubquery = GoodsReceiptItem::query()
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                ->where('goods_receipts.warehouse_id', $warehouseId)
                ->where('goods_receipts.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_receipts.receipt_date', '>', $period['end_date'])
                ->select([
                    'goods_receipt_items.item_id',
                    DB::raw('COALESCE(SUM(goods_receipt_items.base_qty), 0) as after_in'),
                ])
                ->groupBy('goods_receipt_items.item_id');

            $afterOutSubquery = GoodsIssueItem::query()
                ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
                ->where('goods_issues.warehouse_id', $warehouseId)
                ->where('goods_issues.status', DocumentStatus::POSTED->value)
                ->whereDate('goods_issues.issue_date', '>', $period['end_date'])
                ->select([
                    'goods_issue_items.item_id',
                    DB::raw('COALESCE(SUM(goods_issue_items.base_qty), 0) as after_out'),
                ])
                ->groupBy('goods_issue_items.item_id');

            $query->addSelect([
                DB::raw('COALESCE(mi.month_in, 0) as month_in'),
                DB::raw('COALESCE(mo.month_out, 0) as month_out'),
                DB::raw('COALESCE(ai.after_in, 0) as after_in'),
                DB::raw('COALESCE(ao.after_out, 0) as after_out'),
            ])
                ->leftJoinSub($monthInSubquery, 'mi', 'mi.item_id', '=', 'items.id')
                ->leftJoinSub($monthOutSubquery, 'mo', 'mo.item_id', '=', 'items.id')
                ->leftJoinSub($afterInSubquery, 'ai', 'ai.item_id', '=', 'items.id')
                ->leftJoinSub($afterOutSubquery, 'ao', 'ao.item_id', '=', 'items.id');
        }

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern]);
            });
        }

        if ($period === null) {
            match ($stockStatus) {
                'available' => $query->whereRaw('COALESCE(sb.total_stock, 0) > 0'),
                'needs_restock' => $query->where(function ($q): void {
                    $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                        ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
                }),
                default => null,
            };
        }

        $items = $query->orderBy('items.name')->get();

        if ($period !== null) {
            $isCurrentOrFutureMonth = $period['end']->gte(today());
            $computedItems = $items->map(function (Item $item) use ($isCurrentOrFutureMonth): array {
                $currentStock = (float) ($item->getAttribute('total_stock') ?? 0);
                $afterIn = (float) ($item->getAttribute('after_in') ?? 0);
                $afterOut = (float) ($item->getAttribute('after_out') ?? 0);
                $afterNet = $afterIn - $afterOut;
                $monthIn = (float) ($item->getAttribute('month_in') ?? 0);
                $monthOut = (float) ($item->getAttribute('month_out') ?? 0);
                $closingStock = $isCurrentOrFutureMonth ? $currentStock : max(0.0, $currentStock - $afterNet);
                $openingStock = max(0.0, $closingStock - $monthIn + $monthOut);

                return [
                    'item' => $item,
                    'opening' => $openingStock,
                    'in' => $monthIn,
                    'out' => $monthOut,
                    'closing' => $closingStock,
                    'min' => (float) $item->min_stock,
                ];
            })->filter(function (array $entry) use ($stockStatus): bool {
                $closing = $entry['closing'];
                $min = $entry['min'];

                return match ($stockStatus) {
                    'available' => $closing > 0,
                    'needs_restock' => $closing <= 0 || ($min > 0 && $closing <= $min),
                    default => true,
                };
            })->values();

            $lowCount = 0;
            $totalMonthIn = 0.0;
            $totalMonthOut = 0.0;

            $rows = $computedItems->map(function (array $entry, int $idx) use (&$lowCount, &$totalMonthIn, &$totalMonthOut): array {
                /** @var Item $item */
                $item = $entry['item'];
                $closing = $entry['closing'];
                $min = $entry['min'];
                $totalMonthIn += $entry['in'];
                $totalMonthOut += $entry['out'];

                if ($closing <= 0) {
                    $status = 'Habis';
                    $lowCount++;
                } elseif ($min > 0 && $closing <= $min) {
                    $status = 'Menipis';
                    $lowCount++;
                } else {
                    $status = 'Aman';
                }

                return [
                    $idx + 1,
                    $item->sku,
                    $item->name,
                    $item->category?->name ?? 'Barang Klinik',
                    $this->formatNumber($entry['opening']),
                    $this->formatNumber($entry['in']),
                    $this->formatNumber($entry['out']),
                    $this->formatNumber($closing),
                    $this->formatNumber($min),
                    $item->baseUnit?->code ?? '-',
                    $status,
                ];
            })->all();

            return [
                'report_type' => 'clinic_supplies_stock',
                'title' => 'Laporan Stok Barang Klinik',
                'subtitle' => "Rekap stok awal, masuk, keluar, dan stok akhir barang klinik bulan {$period['label']}",
                'period_label' => $period['label'],
                'file_prefix' => $this->appendPeriodToPrefix('laporan-stok-barang-klinik', $period),
                'orientation' => 'landscape',
                'summary' => [
                    ['label' => 'Total Jenis Barang', 'value' => (string) $computedItems->count()],
                    ['label' => 'Total Masuk', 'value' => '+'.$this->formatNumber($totalMonthIn)],
                    ['label' => 'Total Keluar', 'value' => '-'.$this->formatNumber($totalMonthOut)],
                    ['label' => 'Habis / Menipis', 'value' => (string) $lowCount],
                ],
                'sheets' => [
                    [
                        'name' => 'Stok Barang Klinik',
                        'title' => "Rekap Stok Barang Klinik ({$period['label']})",
                        'columns' => ['No', 'Kode', 'Nama Barang', 'Kategori', 'Stok Awal', 'Masuk', 'Keluar', 'Stok Akhir', 'Stok Min', 'Satuan', 'Status'],
                        'rows' => $rows,
                    ],
                ],
            ];
        }

        $lowCount = 0;
        $totalUnits = 0.0;

        $rows = $items->values()->map(function (Item $item, int $idx) use (&$lowCount, &$totalUnits): array {
            $total = (float) ($item->getAttribute('total_stock') ?? 0);
            $min = (float) $item->min_stock;
            $totalUnits += $total;

            if ($total <= 0) {
                $status = 'Habis';
                $lowCount++;
            } elseif ($min > 0 && $total <= $min) {
                $status = 'Menipis';
                $lowCount++;
            } else {
                $status = 'Aman';
            }

            return [
                $idx + 1,
                $item->sku,
                $item->name,
                $item->category?->name ?? 'Barang Klinik',
                $this->formatNumber($total),
                $this->formatNumber($min),
                $item->baseUnit?->code ?? '-',
                $status,
            ];
        })->all();

        return [
            'report_type' => 'clinic_supplies_stock',
            'title' => 'Laporan Stok Barang Klinik',
            'subtitle' => $warehouse ? "Gudang: {$warehouse->name}" : 'Seluruh stok barang penunjang klinik',
            'period_label' => null,
            'file_prefix' => 'laporan-stok-barang-klinik',
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Total Jenis Barang', 'value' => (string) $items->count()],
                ['label' => 'Total Unit Stok', 'value' => $this->formatNumber($totalUnits)],
                ['label' => 'Habis / Menipis', 'value' => (string) $lowCount],
            ],
            'sheets' => [
                [
                    'name' => 'Stok Barang Klinik',
                    'title' => 'Daftar Stok Barang Klinik',
                    'columns' => ['No', 'Kode', 'Nama Barang', 'Kategori', 'Stok Tersedia', 'Stok Min', 'Satuan', 'Status'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClinicSuppliesHistoryReport(Request $request): array
    {
        $period = $this->resolveMonthPeriod($request);
        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $period);
        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;
        $search = trim((string) $request->input('search', ''));
        $direction = (string) $request->input('direction', 'all');
        $itemId = $request->input('item_id');
        $itemIdFilter = ($itemId !== null && $itemId !== '' && is_numeric($itemId)) ? (int) $itemId : null;

        $entries = [];

        if ($direction !== 'out') {
            $receiptsQuery = GoodsReceipt::query()
                ->where('warehouse_id', $warehouseId)
                ->where('status', DocumentStatus::POSTED->value)
                ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
                ->with([
                    'supplier:id,name',
                    'creator:id,name',
                    'items' => fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_type', ItemType::CLINIC_SUPPLY->value)),
                    'items.item:id,sku,name,item_type,base_unit_id',
                    'items.item.baseUnit:id,code',
                    'items.inputUnit:id,code',
                ]);

            if ($dateFrom !== '') {
                $receiptsQuery->whereDate('receipt_date', '>=', $dateFrom);
            }
            if ($dateTo !== '') {
                $receiptsQuery->whereDate('receipt_date', '<=', $dateTo);
            }

            foreach ($receiptsQuery->get() as $receipt) {
                $source = $receipt->source_name ?: ($receipt->supplier?->name ?? 'Gudang Umum');
                foreach ($receipt->items as $line) {
                    if ($itemIdFilter !== null && (int) $line->item_id !== $itemIdFilter) {
                        continue;
                    }
                    $itemName = $line->item?->name ?? 'Barang';
                    $itemSku = $line->item?->sku ?? '';
                    if ($search !== '') {
                        $haystack = mb_strtolower(implode(' ', [
                            $receipt->receipt_number,
                            $source,
                            (string) ($receipt->notes ?? ''),
                            $itemName,
                            $itemSku,
                        ]));
                        if (! str_contains($haystack, mb_strtolower($search))) {
                            continue;
                        }
                    }

                    $entries[] = [
                        'sort_date' => $receipt->receipt_date?->toDateString() ?? '',
                        'sort_created' => $receipt->created_at?->getTimestamp() ?? 0,
                        'sort_id' => $line->id,
                        'direction' => 'in',
                        'qty' => (float) $line->base_qty,
                        'row' => [
                            $this->formatDate($receipt->receipt_date),
                            'Masuk',
                            $receipt->receipt_number,
                            $itemName,
                            '+'.$this->formatNumber((float) $line->base_qty),
                            $line->item?->baseUnit?->code ?? '-',
                            $source,
                            $receipt->creator?->name ?? '-',
                            $receipt->notes ?: '-',
                        ],
                    ];
                }
            }
        }

        if ($direction !== 'in') {
            $issuesQuery = GoodsIssue::query()
                ->where('warehouse_id', $warehouseId)
                ->where('status', DocumentStatus::POSTED->value)
                ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
                ->with([
                    'creator:id,name',
                    'firstAidKit:id,name',
                    'items' => fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_type', ItemType::CLINIC_SUPPLY->value)),
                    'items.item:id,sku,name,item_type,base_unit_id',
                    'items.item.baseUnit:id,code',
                    'items.inputUnit:id,code',
                ]);

            if ($dateFrom !== '') {
                $issuesQuery->whereDate('issue_date', '>=', $dateFrom);
            }
            if ($dateTo !== '') {
                $issuesQuery->whereDate('issue_date', '<=', $dateTo);
            }

            foreach ($issuesQuery->get() as $issue) {
                $destination = $issue->recipient_unit ?: ($issue->firstAidKit?->name ?? $issue->issue_type->label());
                foreach ($issue->items as $line) {
                    if ($itemIdFilter !== null && (int) $line->item_id !== $itemIdFilter) {
                        continue;
                    }
                    $itemName = $line->item?->name ?? 'Barang';
                    $itemSku = $line->item?->sku ?? '';
                    if ($search !== '') {
                        $haystack = mb_strtolower(implode(' ', [
                            $issue->issue_number,
                            $destination,
                            $issue->issue_type->label(),
                            (string) ($issue->notes ?? ''),
                            $itemName,
                            $itemSku,
                        ]));
                        if (! str_contains($haystack, mb_strtolower($search))) {
                            continue;
                        }
                    }

                    $entries[] = [
                        'sort_date' => $issue->issue_date?->toDateString() ?? '',
                        'sort_created' => $issue->created_at?->getTimestamp() ?? 0,
                        'sort_id' => $line->id,
                        'direction' => 'out',
                        'qty' => (float) $line->base_qty,
                        'row' => [
                            $this->formatDate($issue->issue_date),
                            'Keluar',
                            $issue->issue_number,
                            $itemName,
                            '-'.$this->formatNumber((float) $line->base_qty),
                            $line->item?->baseUnit?->code ?? '-',
                            $destination,
                            $issue->creator?->name ?? '-',
                            $issue->notes ?: '-',
                        ],
                    ];
                }
            }
        }

        usort($entries, function (array $a, array $b): int {
            $cmpDate = strcmp($b['sort_date'], $a['sort_date']);
            if ($cmpDate !== 0) {
                return $cmpDate;
            }
            $cmpCreated = $b['sort_created'] <=> $a['sort_created'];
            if ($cmpCreated !== 0) {
                return $cmpCreated;
            }

            return $b['sort_id'] <=> $a['sort_id'];
        });

        $totalIn = 0.0;
        $totalOut = 0.0;
        $rows = [];
        foreach ($entries as $idx => $entry) {
            if ($entry['direction'] === 'in') {
                $totalIn += $entry['qty'];
            } else {
                $totalOut += $entry['qty'];
            }
            $rows[] = array_merge([$idx + 1], $entry['row']);
        }

        return [
            'report_type' => 'clinic_supplies_history',
            'title' => 'Laporan Riwayat Barang Masuk & Keluar Klinik',
            'subtitle' => 'Buku keluar-masuk barang penunjang operasional klinik',
            'period_label' => $period['label'] ?? null,
            'file_prefix' => $this->appendPeriodToPrefix('riwayat-barang-klinik', $period),
            'orientation' => 'landscape',
            'summary' => [
                ['label' => 'Total Catatan', 'value' => (string) count($rows)],
                ['label' => 'Total Masuk', 'value' => '+'.$this->formatNumber($totalIn)],
                ['label' => 'Total Keluar', 'value' => '-'.$this->formatNumber($totalOut)],
            ],
            'sheets' => [
                [
                    'name' => 'Riwayat Barang Klinik',
                    'title' => 'Riwayat Barang Masuk & Keluar Klinik',
                    'columns' => ['No', 'Tanggal', 'Jenis', 'No. Catatan', 'Nama Barang', 'Jumlah', 'Satuan', 'Keterangan / Tujuan', 'Petugas', 'Catatan'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     raw: string,
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     label: string
     * }|null
     */
    private function resolveMonthPeriod(Request $request): ?array
    {
        $raw = trim((string) $request->input('month', ''));
        if ($raw === '' || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) !== 1) {
            return null;
        }

        $parsed = Carbon::createFromFormat('!Y-m', $raw);
        if (! $parsed instanceof Carbon) {
            return null;
        }

        $start = $parsed->copy()->startOfMonth();
        $end = $parsed->copy()->endOfMonth();

        return [
            'raw' => $raw,
            'start' => $start,
            'end' => $end,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'label' => $start->copy()->locale('id')->translatedFormat('F Y'),
        ];
    }

    /**
     * @param  array{
     *     raw: string,
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     label: string
     * }|null  $period
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request, ?array $period): array
    {
        if ($period !== null) {
            return [$period['start_date'], $period['end_date']];
        }

        return [
            trim((string) $request->input('date_from', '')),
            trim((string) $request->input('date_to', '')),
        ];
    }

    /**
     * @param  array{
     *     raw: string,
     *     start: Carbon,
     *     end: Carbon,
     *     start_date: string,
     *     end_date: string,
     *     label: string
     * }|null  $period
     */
    private function appendPeriodToPrefix(string $prefix, ?array $period): string
    {
        if ($period !== null) {
            return "{$prefix}-{$period['raw']}";
        }

        return $prefix;
    }

    private function formatNumber(float|int|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $num = (float) $value;
        if (fmod($num, 1.0) === 0.0) {
            return number_format($num, 0, ',', '.');
        }

        return rtrim(rtrim(number_format($num, 2, ',', '.'), '0'), ',');
    }

    private function formatDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        try {
            return Carbon::parse((string) $value)->locale('id')->translatedFormat('d M Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
