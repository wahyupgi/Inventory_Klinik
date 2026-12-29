<?php

namespace App\Http\Controllers\Master;

use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreClinicSupplyIssueRequest;
use App\Http\Requests\Master\StoreClinicSupplyReceiptRequest;
use App\Http\Requests\Master\UpdateClinicSupplyIssueRequest;
use App\Http\Requests\Master\UpdateClinicSupplyReceiptRequest;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClinicSupplyController extends Controller
{
    public function __construct(
        private readonly GoodsReceiptService $goodsReceiptService,
        private readonly GoodsIssueService $goodsIssueService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        if (
            ! $user
            || (
                ! $user->can('stocks.view')
                && ! $user->can('goods_receipts.view')
                && ! $user->can('goods_issues.view')
            )
        ) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses halaman Barang Klinik.');
        }

        $rawTab = (string) $request->input('tab', 'stocks');
        $direction = (string) $request->input('direction', 'all');

        // Map legacy tab names cleanly to the 2-tab Opsi 1 layout
        if ($rawTab === 'in') {
            $tab = 'history';
            if (! $request->filled('direction')) {
                $direction = 'in';
            }
        } elseif ($rawTab === 'out') {
            $tab = 'history';
            if (! $request->filled('direction')) {
                $direction = 'out';
            }
        } elseif ($rawTab === 'items') {
            $tab = 'stocks';
        } elseif (in_array($rawTab, ['stocks', 'history'], true)) {
            $tab = $rawTab;
        } else {
            $tab = 'stocks';
        }

        if (! in_array($direction, ['all', 'in', 'out'], true)) {
            $direction = 'all';
        }

        $search = trim((string) $request->input('search', ''));
        $stockStatus = (string) $request->input('stock_status', 'all');
        $dateFromRaw = trim((string) $request->input('date_from', ''));
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFromRaw) === 1 ? $dateFromRaw : '';
        $dateToRaw = trim((string) $request->input('date_to', ''));
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateToRaw) === 1 ? $dateToRaw : '';
        $itemIdParam = $request->input('item_id');
        $itemIdFilter = ($itemIdParam !== null && $itemIdParam !== '' && is_numeric($itemIdParam))
            ? (int) $itemIdParam
            : null;
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);
        $activePage = max((int) $request->input('page', 1), 1);

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id;

        $stockByItem = $warehouseId
            ? StockBalance::query()
                ->where('warehouse_id', $warehouseId)
                ->select('item_id', DB::raw('SUM(qty_on_hand) as total_qty'))
                ->groupBy('item_id')
                ->pluck('total_qty', 'item_id')
            : collect();

        $stockSubquery = StockBalance::query()
            ->select([
                'item_id',
                DB::raw('SUM(qty_on_hand) as total_stock'),
                DB::raw('MAX(last_movement_at) as last_movement_at'),
            ])
            ->where('warehouse_id', $warehouseId ?? 0)
            ->groupBy('item_id');

        $monthInSubquery = GoodsReceiptItem::query()
            ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
            ->where('goods_receipts.warehouse_id', $warehouseId ?? 0)
            ->where('goods_receipts.status', DocumentStatus::POSTED->value)
            ->select([
                'goods_receipt_items.item_id',
                DB::raw('COALESCE(SUM(goods_receipt_items.base_qty), 0) as month_in'),
            ])
            ->groupBy('goods_receipt_items.item_id');

        $monthOutSubquery = GoodsIssueItem::query()
            ->join('goods_issues', 'goods_issues.id', '=', 'goods_issue_items.goods_issue_id')
            ->where('goods_issues.warehouse_id', $warehouseId ?? 0)
            ->where('goods_issues.status', DocumentStatus::POSTED->value)
            ->select([
                'goods_issue_items.item_id',
                DB::raw('COALESCE(SUM(goods_issue_items.base_qty), 0) as month_out'),
            ])
            ->groupBy('goods_issue_items.item_id');

        // Summary metrics for Barang Klinik
        $summaryRow = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', ItemType::CLINIC_SUPPLY->value)
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->leftJoinSub($monthInSubquery, 'mi', 'mi.item_id', '=', 'items.id')
            ->leftJoinSub($monthOutSubquery, 'mo', 'mo.item_id', '=', 'items.id')
            ->selectRaw(
                'COUNT(items.id) as total_items, '.
                'COALESCE(SUM(COALESCE(sb.total_stock, 0)), 0) as total_stock_units, '.
                'COALESCE(SUM(COALESCE(mi.month_in, 0)), 0) as month_in, '.
                'COALESCE(SUM(COALESCE(mo.month_out, 0)), 0) as month_out, '.
                'SUM(CASE WHEN COALESCE(sb.total_stock, 0) <= 0 OR (items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock) THEN 1 ELSE 0 END) as low_stock_items'
            )
            ->first();

        $totalInRecords = GoodsReceipt::query()
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('status', DocumentStatus::POSTED->value)
            ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
            ->count();

        $totalOutRecords = GoodsIssue::query()
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('status', DocumentStatus::POSTED->value)
            ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
            ->count();

        // Tab 1: Stok Barang Klinik
        $supplyStocksQuery = Item::query()
            ->where('items.is_active', true)
            ->where('items.item_type', ItemType::CLINIC_SUPPLY->value)
            ->select([
                'items.*',
                DB::raw('COALESCE(sb.total_stock, 0) as total_stock'),
                DB::raw('COALESCE(mi.month_in, 0) as month_in'),
                DB::raw('COALESCE(mo.month_out, 0) as month_out'),
                'sb.last_movement_at',
            ])
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
            ->leftJoinSub($monthInSubquery, 'mi', 'mi.item_id', '=', 'items.id')
            ->leftJoinSub($monthOutSubquery, 'mo', 'mo.item_id', '=', 'items.id')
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
            ]);

        if ($tab === 'stocks') {
            if ($search !== '') {
                $pattern = '%'.mb_strtolower($search).'%';
                $supplyStocksQuery->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(items.barcode, '')) LIKE ?", [$pattern])
                        ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(items.description, '')) LIKE ?", [$pattern]);
                });
            }

            match ($stockStatus) {
                'available' => $supplyStocksQuery->whereRaw('COALESCE(sb.total_stock, 0) > 0'),
                'needs_restock' => $supplyStocksQuery->where(function ($q): void {
                    $q->whereRaw('COALESCE(sb.total_stock, 0) <= 0')
                        ->orWhereRaw('items.min_stock > 0 AND COALESCE(sb.total_stock, 0) <= items.min_stock');
                }),
                default => null,
            };
        }

        $supplyStocks = $supplyStocksQuery
            ->orderBy('items.name')
            ->orderBy('items.id')
            ->paginate($perPage, ['*'], 'page', $tab === 'stocks' ? $activePage : 1)
            ->withQueryString()
            ->through(function (Item $item): array {
                $totalStock = (float) ($item->getAttribute('total_stock') ?? 0);
                $minStock = (float) $item->min_stock;
                $maxStock = $item->max_stock !== null ? (float) $item->max_stock : null;

                if ($totalStock <= 0) {
                    $computedStatus = 'out_of_stock';
                } elseif ($minStock > 0 && $totalStock <= $minStock) {
                    $computedStatus = 'low';
                } elseif ($maxStock !== null && $maxStock > 0 && $totalStock > $maxStock) {
                    $computedStatus = 'overstock';
                } else {
                    $computedStatus = 'normal';
                }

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
                    'month_in' => (float) ($item->getAttribute('month_in') ?? 0),
                    'month_out' => (float) ($item->getAttribute('month_out') ?? 0),
                    'stock_status' => $computedStatus,
                    'avg_unit_cost' => null,
                    'stock_value' => null,
                    'active_batches_count' => 0,
                    'quarantined_batches_count' => 0,
                    'expired_batches_count' => 0,
                    'nearest_expiry_date' => null,
                    'nearest_expiry_days' => null,
                    'last_movement_at' => $item->getAttribute('last_movement_at'),
                    'batches' => [],
                ];
            });

        // Tab 2: Unified History (Masuk & Keluar)
        $historyPage = $tab === 'history' ? $activePage : 1;
        $historyEntries = [];

        $includeReceipts = $tab !== 'history' || $direction !== 'out';
        $includeIssues = $tab !== 'history' || $direction !== 'in';

        if ($includeReceipts) {
            $receipts = GoodsReceipt::query()
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->where('status', DocumentStatus::POSTED->value)
                ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
                ->when($tab === 'history' && $dateFrom !== '', fn ($q) => $q->whereDate('receipt_date', '>=', $dateFrom))
                ->when($tab === 'history' && $dateTo !== '', fn ($q) => $q->whereDate('receipt_date', '<=', $dateTo))
                ->when($tab === 'history' && $itemIdFilter !== null, fn ($q) => $q->whereHas('items', fn ($iq) => $iq->where('item_id', $itemIdFilter)))
                ->with([
                    'supplier:id,code,name',
                    'creator:id,name',
                    'poster:id,name',
                    'items.item:id,sku,name,item_type,base_unit_id,track_batch,track_expiry',
                    'items.item.baseUnit:id,code,name',
                    'items.inputUnit:id,code,name,allow_decimal',
                    'items.storageLocation:id,code,name',
                ])
                ->orderByDesc('receipt_date')
                ->orderByDesc('id')
                ->get();

            foreach ($receipts as $r) {
                $isPure = $r->items->isNotEmpty()
                    && $r->items->every(fn ($line): bool => $line->item?->item_type === ItemType::CLINIC_SUPPLY);

                $documentPayload = [
                    'id' => $r->id,
                    'receipt_number' => $r->receipt_number,
                    'warehouse_id' => $r->warehouse_id,
                    'supplier_id' => $r->supplier_id,
                    'supplier' => $r->supplier ? [
                        'id' => $r->supplier->id,
                        'code' => $r->supplier->code,
                        'name' => $r->supplier->name,
                    ] : null,
                    'source_name' => $r->source_name ?: ($r->supplier?->name ?? 'Gudang / Pengadaan'),
                    'receipt_date' => $r->receipt_date?->toDateString(),
                    'supplier_invoice_no' => $r->supplier_invoice_no,
                    'status' => $r->status->value,
                    'reversal_reason' => $r->reversal_reason,
                    'notes' => $r->notes,
                    'has_attachment' => $r->attachment_path !== null && $r->attachment_path !== '',
                    'created_by_name' => $r->creator?->name,
                    'posted_by_name' => $r->poster?->name,
                    'posted_at' => $r->posted_at?->toIso8601String(),
                    'items_count' => $r->items->count(),
                    'total_value' => null,
                    'is_pure_clinic_supply' => $isPure,
                    'items' => $r->items->map(fn ($line) => [
                        'id' => $line->id,
                        'item_id' => $line->item_id,
                        'item_sku' => $line->item?->sku,
                        'item_name' => $line->item?->name,
                        'base_unit_code' => $line->item?->baseUnit?->code,
                        'batch_id' => $line->batch_id,
                        'batch_number' => $line->batch_number,
                        'expiry_date' => $line->expiry_date?->toDateString(),
                        'storage_location_id' => $line->storage_location_id,
                        'storage_location_name' => $line->storageLocation?->name,
                        'input_unit_id' => $line->input_unit_id,
                        'input_unit_code' => $line->inputUnit?->code,
                        'input_qty' => (float) $line->input_qty,
                        'conversion_factor' => (float) $line->conversion_factor,
                        'base_qty' => (float) $line->base_qty,
                        'unit_cost' => $line->unit_cost !== null ? (float) $line->unit_cost : null,
                    ])->values()->all(),
                ];

                $sourceLabel = $r->source_name ?: ($r->supplier?->name ?? 'Gudang Umum');

                foreach ($r->items as $line) {
                    if ($line->item?->item_type !== ItemType::CLINIC_SUPPLY) {
                        continue;
                    }

                    if ($tab === 'history') {
                        if ($itemIdFilter !== null && (int) $line->item_id !== $itemIdFilter) {
                            continue;
                        }
                        if ($search !== '') {
                            $haystack = mb_strtolower(implode(' ', [
                                $r->receipt_number,
                                $sourceLabel,
                                (string) ($r->notes ?? ''),
                                (string) ($line->item?->name ?? ''),
                                (string) ($line->item?->sku ?? ''),
                            ]));
                            if (! str_contains($haystack, mb_strtolower($search))) {
                                continue;
                            }
                        }
                    }

                    $historyEntries[] = [
                        'sort_date' => $r->receipt_date?->toDateString() ?? '',
                        'sort_created' => $r->posted_at?->getTimestamp() ?? $r->created_at?->getTimestamp() ?? 0,
                        'sort_id' => (int) $line->id,
                        'row' => [
                            'uid' => "in-{$r->id}-{$line->id}",
                            'direction' => 'in',
                            'date' => $r->receipt_date?->toDateString(),
                            'document_id' => $r->id,
                            'document_number' => $r->receipt_number,
                            'item_id' => (int) $line->item_id,
                            'item_sku' => $line->item?->sku,
                            'item_name' => $line->item?->name ?? 'Barang',
                            'base_unit_code' => $line->item?->baseUnit?->code,
                            'input_qty' => (float) $line->input_qty,
                            'input_unit_code' => $line->inputUnit?->code ?? $line->item?->baseUnit?->code,
                            'conversion_factor' => (float) $line->conversion_factor,
                            'base_qty' => (float) $line->base_qty,
                            'qty_after' => null,
                            'label' => $sourceLabel,
                            'notes' => $r->notes,
                            'creator_name' => $r->creator?->name,
                            'is_pure_clinic_supply' => $isPure,
                            'document' => $documentPayload,
                        ],
                    ];
                }
            }
        }

        if ($includeIssues) {
            $issues = GoodsIssue::query()
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->where('status', DocumentStatus::POSTED->value)
                ->whereHas('items.item', fn ($q) => $q->where('item_type', ItemType::CLINIC_SUPPLY->value))
                ->when($tab === 'history' && $dateFrom !== '', fn ($q) => $q->whereDate('issue_date', '>=', $dateFrom))
                ->when($tab === 'history' && $dateTo !== '', fn ($q) => $q->whereDate('issue_date', '<=', $dateTo))
                ->when($tab === 'history' && $itemIdFilter !== null, fn ($q) => $q->whereHas('items', fn ($iq) => $iq->where('item_id', $itemIdFilter)))
                ->with([
                    'creator:id,name',
                    'poster:id,name',
                    'firstAidKit:id,code,name,location',
                    'patientVisit:id,goods_issue_id',
                    'items.item:id,sku,name,item_type,base_unit_id,track_batch,track_expiry',
                    'items.item.baseUnit:id,code,name',
                    'items.inputUnit:id,code,name,allow_decimal',
                ])
                ->orderByDesc('issue_date')
                ->orderByDesc('id')
                ->get();

            foreach ($issues as $issue) {
                $isPure = $issue->items->isNotEmpty()
                    && $issue->items->every(fn ($line): bool => $line->item?->item_type === ItemType::CLINIC_SUPPLY)
                    && $issue->patientVisit === null
                    && $issue->issue_type !== IssueType::P3K_REFILL;

                $documentPayload = [
                    'id' => $issue->id,
                    'issue_number' => $issue->issue_number,
                    'warehouse_id' => $issue->warehouse_id,
                    'issue_date' => $issue->issue_date?->toDateString(),
                    'issue_type' => $issue->issue_type->value,
                    'issue_type_label' => $issue->issue_type->label(),
                    'first_aid_kit_id' => $issue->first_aid_kit_id,
                    'first_aid_kit_name' => $issue->firstAidKit?->name,
                    'recipient_unit' => $issue->recipient_unit,
                    'reference_code' => $issue->reference_code,
                    'status' => $issue->status->value,
                    'reversal_reason' => $issue->reversal_reason,
                    'notes' => $issue->notes,
                    'created_by_name' => $issue->creator?->name,
                    'posted_by_name' => $issue->poster?->name,
                    'posted_at' => $issue->posted_at?->toIso8601String(),
                    'items_count' => $issue->items->count(),
                    'is_pure_clinic_supply' => $isPure,
                    'items' => $issue->items->map(fn ($line) => [
                        'id' => $line->id,
                        'item_id' => $line->item_id,
                        'item_sku' => $line->item?->sku,
                        'item_name' => $line->item?->name,
                        'base_unit_code' => $line->item?->baseUnit?->code,
                        'batch_id' => $line->batch_id,
                        'batch_number' => null,
                        'expiry_date' => null,
                        'input_unit_id' => $line->input_unit_id,
                        'input_unit_code' => $line->inputUnit?->code,
                        'input_qty' => (float) $line->input_qty,
                        'conversion_factor' => (float) $line->conversion_factor,
                        'base_qty' => (float) $line->base_qty,
                        'unit_cost' => $line->unit_cost !== null ? (float) $line->unit_cost : null,
                    ])->values()->all(),
                ];

                $destinationLabel = $issue->recipient_unit
                    ?: ($issue->firstAidKit?->name ?? $issue->issue_type->label());

                foreach ($issue->items as $line) {
                    if ($line->item?->item_type !== ItemType::CLINIC_SUPPLY) {
                        continue;
                    }

                    if ($tab === 'history') {
                        if ($itemIdFilter !== null && (int) $line->item_id !== $itemIdFilter) {
                            continue;
                        }
                        if ($search !== '') {
                            $haystack = mb_strtolower(implode(' ', [
                                $issue->issue_number,
                                $destinationLabel,
                                $issue->issue_type->label(),
                                (string) ($issue->notes ?? ''),
                                (string) ($line->item?->name ?? ''),
                                (string) ($line->item?->sku ?? ''),
                            ]));
                            if (! str_contains($haystack, mb_strtolower($search))) {
                                continue;
                            }
                        }
                    }

                    $historyEntries[] = [
                        'sort_date' => $issue->issue_date?->toDateString() ?? '',
                        'sort_created' => $issue->posted_at?->getTimestamp() ?? $issue->created_at?->getTimestamp() ?? 0,
                        'sort_id' => (int) $line->id,
                        'row' => [
                            'uid' => "out-{$issue->id}-{$line->id}",
                            'direction' => 'out',
                            'date' => $issue->issue_date?->toDateString(),
                            'document_id' => $issue->id,
                            'document_number' => $issue->issue_number,
                            'item_id' => (int) $line->item_id,
                            'item_sku' => $line->item?->sku,
                            'item_name' => $line->item?->name ?? 'Barang',
                            'base_unit_code' => $line->item?->baseUnit?->code,
                            'input_qty' => (float) $line->input_qty,
                            'input_unit_code' => $line->inputUnit?->code ?? $line->item?->baseUnit?->code,
                            'conversion_factor' => (float) $line->conversion_factor,
                            'base_qty' => (float) $line->base_qty,
                            'qty_after' => null,
                            'label' => $destinationLabel,
                            'notes' => $issue->notes,
                            'creator_name' => $issue->creator?->name,
                            'is_pure_clinic_supply' => $isPure,
                            'document' => $documentPayload,
                        ],
                    ];
                }
            }
        }

        // Attach latest matching StockMovement id and qty_after so same-day ordering follows the ledger
        if ($historyEntries !== []) {
            $receiptDocIds = [];
            $issueDocIds = [];
            $itemIds = [];

            foreach ($historyEntries as $entry) {
                $r = $entry['row'];
                $itemIds[] = $r['item_id'];
                if ($r['direction'] === 'in') {
                    $receiptDocIds[] = $r['document_id'];
                } else {
                    $issueDocIds[] = $r['document_id'];
                }
            }

            $movements = StockMovement::query()
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->whereIn('item_id', array_values(array_unique($itemIds)))
                ->where(function ($q) use ($receiptDocIds, $issueDocIds): void {
                    if ($receiptDocIds !== []) {
                        $q->orWhere(function ($sq) use ($receiptDocIds): void {
                            $sq->where('reference_type', 'goods_receipt')
                                ->where('movement_type', MovementType::RECEIPT->value)
                                ->whereIn('reference_id', array_values(array_unique($receiptDocIds)));
                        });
                    }
                    if ($issueDocIds !== []) {
                        $q->orWhere(function ($sq) use ($issueDocIds): void {
                            $sq->where('reference_type', 'goods_issue')
                                ->where('movement_type', MovementType::ISSUE->value)
                                ->whereIn('reference_id', array_values(array_unique($issueDocIds)));
                        });
                    }
                })
                ->orderByDesc('id')
                ->get(['id', 'reference_type', 'reference_id', 'item_id', 'qty_after']);

            $movementMetaMap = [];
            foreach ($movements as $m) {
                $key = "{$m->reference_type}|{$m->reference_id}|{$m->item_id}";
                if (! array_key_exists($key, $movementMetaMap)) {
                    $movementMetaMap[$key] = [
                        'id' => (int) $m->id,
                        'qty_after' => (float) $m->qty_after,
                    ];
                }
            }

            foreach ($historyEntries as &$entry) {
                $refType = $entry['row']['direction'] === 'in' ? 'goods_receipt' : 'goods_issue';
                $key = "{$refType}|{$entry['row']['document_id']}|{$entry['row']['item_id']}";
                $meta = $movementMetaMap[$key] ?? null;
                $entry['sort_movement_id'] = $meta['id'] ?? 0;
                $entry['row']['qty_after'] = $meta['qty_after']
                    ?? (float) ($stockByItem->get($entry['row']['item_id']) ?? 0);
            }
            unset($entry);
        }

        usort($historyEntries, function (array $a, array $b): int {
            $cmpDate = strcmp($b['sort_date'], $a['sort_date']);
            if ($cmpDate !== 0) {
                return $cmpDate;
            }
            $cmpMovement = ($b['sort_movement_id'] ?? 0) <=> ($a['sort_movement_id'] ?? 0);
            if ($cmpMovement !== 0) {
                return $cmpMovement;
            }
            $cmpCreated = $b['sort_created'] <=> $a['sort_created'];
            if ($cmpCreated !== 0) {
                return $cmpCreated;
            }

            return $b['sort_id'] <=> $a['sort_id'];
        });

        $totalHistory = count($historyEntries);
        $offset = ($historyPage - 1) * $perPage;
        $pageRows = array_map(
            fn (array $entry): array => $entry['row'],
            array_slice($historyEntries, $offset, $perPage)
        );

        $history = (new LengthAwarePaginator(
            $pageRows,
            $totalHistory,
            $perPage,
            $historyPage,
            ['path' => $request->url()]
        ))->withQueryString();

        // Full dropdown options for Barang Masuk & Barang Keluar forms
        $supplyItems = Item::query()
            ->active()
            ->where('item_type', ItemType::CLINIC_SUPPLY->value)
            ->with([
                'baseUnit:id,code,name,allow_decimal',
                'unitConversions' => fn ($q) => $q->where('is_active', true)->with('fromUnit:id,code,name,allow_decimal'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Item $item): array => [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'item_type' => $item->item_type->value,
                'track_batch' => $item->track_batch,
                'track_expiry' => $item->track_expiry,
                'base_unit_id' => $item->base_unit_id,
                'base_unit_code' => $item->baseUnit?->code,
                'available_stock' => (float) ($stockByItem->get($item->id) ?? 0),
                'min_stock' => (float) $item->min_stock,
                'max_stock' => $item->max_stock !== null ? (float) $item->max_stock : null,
                'units' => collect([
                    $item->baseUnit ? [
                        'id' => $item->baseUnit->id,
                        'code' => $item->baseUnit->code,
                        'name' => $item->baseUnit->name,
                        'allow_decimal' => (bool) $item->baseUnit->allow_decimal,
                        'conversion_factor' => 1.0,
                    ] : null,
                    ...$item->unitConversions->map(fn ($c) => $c->fromUnit ? [
                        'id' => $c->fromUnit->id,
                        'code' => $c->fromUnit->code,
                        'name' => $c->fromUnit->name,
                        'allow_decimal' => (bool) $c->fromUnit->allow_decimal,
                        'conversion_factor' => (float) $c->conversion_factor,
                    ] : null)->all(),
                ])->filter()->unique('id')->values()->all(),
            ]);

        $lowStockItems = $supplyItems
            ->filter(fn (array $item): bool => $item['available_stock'] <= 0 || ($item['min_stock'] > 0 && $item['available_stock'] <= $item['min_stock']))
            ->sortBy([
                ['available_stock', 'asc'],
                ['name', 'asc'],
            ])
            ->values()
            ->map(function (array $item): array {
                $target = ($item['max_stock'] !== null && $item['max_stock'] > $item['min_stock'])
                    ? $item['max_stock']
                    : max($item['min_stock'] * 2, 10);

                return [
                    'id' => $item['id'],
                    'name' => $item['name'],
                    'base_unit_id' => $item['base_unit_id'],
                    'base_unit_code' => $item['base_unit_code'] ?? '',
                    'total_stock' => $item['available_stock'],
                    'min_stock' => $item['min_stock'],
                    'suggested_qty' => max(1, ceil($target - $item['available_stock'])),
                    'track_expiry' => $item['track_expiry'],
                ];
            })
            ->all();

        $supplyItems = $supplyItems->values()->all();

        $categories = collect(ItemCategory::activeOptionsCached())
            ->filter(fn (array $cat): bool => $cat['item_type'] === ItemType::CLINIC_SUPPLY->value)
            ->values()
            ->all();

        if ($categories === []) {
            ItemCategory::ensureClinicSupplyCategory();
            $categories = collect(ItemCategory::activeOptionsCached())
                ->filter(fn (array $cat): bool => $cat['item_type'] === ItemType::CLINIC_SUPPLY->value)
                ->values()
                ->all();
        }

        return Inertia::render('Master/ClinicSupplies/Index', [
            'supplyStocks' => $supplyStocks,
            'history' => $history,
            'supplyItems' => $supplyItems,
            'lowStockItems' => $lowStockItems,
            'categories' => $categories,
            'units' => Unit::activeOptionsCached(),
            'summary' => [
                'total_items' => (int) ($summaryRow?->total_items ?? 0),
                'total_stock_units' => (float) ($summaryRow?->total_stock_units ?? 0),
                'low_stock_items' => (int) ($summaryRow?->low_stock_items ?? 0),
                'month_in' => (float) ($summaryRow?->month_in ?? 0),
                'month_out' => (float) ($summaryRow?->month_out ?? 0),
                'total_in_records' => $totalInRecords,
                'total_out_records' => $totalOutRecords,
            ],
            'tab' => $tab,
            'filters' => [
                'search' => $search,
                'stock_status' => $stockStatus,
                'direction' => $direction,
                'item_id' => $itemIdFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function storeReceipt(StoreClinicSupplyReceiptRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $receipt = DB::transaction(function () use ($validated, $actor): GoodsReceipt {
            $created = $this->goodsReceiptService->createDraft($validated, null, $actor);

            return $this->goodsReceiptService->post(
                $created,
                $actor,
                $validated['idempotency_key'] ?? null
            );
        });

        return back()->with('success', "Barang masuk {$receipt->receipt_number} berhasil dicatat dan stok telah bertambah.");
    }

    public function updateReceipt(UpdateClinicSupplyReceiptRequest $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        if (! $this->isPureClinicSupplyReceipt($goodsReceipt)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->goodsReceiptService->updateDraft(
            $goodsReceipt,
            $request->validated(),
            null,
            $actor
        );

        return back()->with('success', "Catatan barang masuk {$updated->receipt_number} berhasil diperbarui.");
    }

    public function destroyReceipt(Request $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        Gate::authorize('delete', $goodsReceipt);

        if (! $this->isPureClinicSupplyReceipt($goodsReceipt)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->goodsReceiptService->deleteDraft($goodsReceipt, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Catatan barang masuk berhasil dihapus dan stok telah disesuaikan.');
    }

    public function storeIssue(StoreClinicSupplyIssueRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $issue = DB::transaction(function () use ($validated, $actor): GoodsIssue {
            $created = $this->goodsIssueService->createDraft($validated, $actor);

            return $this->goodsIssueService->post(
                $created,
                $actor,
                $validated['idempotency_key'] ?? null
            );
        });

        return back()->with('success', "Barang keluar {$issue->issue_number} berhasil dicatat dan stok telah berkurang.");
    }

    public function updateIssue(UpdateClinicSupplyIssueRequest $request, GoodsIssue $goodsIssue): RedirectResponse
    {
        if (! $this->isPureClinicSupplyIssue($goodsIssue)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->goodsIssueService->updateDraft($goodsIssue, $request->validated(), $actor);

        return back()->with('success', "Catatan barang keluar {$updated->issue_number} berhasil diperbarui.");
    }

    public function destroyIssue(Request $request, GoodsIssue $goodsIssue): RedirectResponse
    {
        Gate::authorize('delete', $goodsIssue);

        if (! $this->isPureClinicSupplyIssue($goodsIssue)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->goodsIssueService->deleteDraft($goodsIssue, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Catatan barang keluar berhasil dihapus dan stok telah dikembalikan.');
    }

    private function isPureClinicSupplyReceipt(GoodsReceipt $receipt): bool
    {
        return $receipt->items()->exists()
            && $receipt->items()
                ->whereHas('item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
                ->doesntExist();
    }

    private function isPureClinicSupplyIssue(GoodsIssue $issue): bool
    {
        return $issue->issue_type !== IssueType::P3K_REFILL
            && ! $issue->patientVisit()->exists()
            && $issue->items()->exists()
            && $issue->items()
                ->whereHas('item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
                ->doesntExist();
    }
}
