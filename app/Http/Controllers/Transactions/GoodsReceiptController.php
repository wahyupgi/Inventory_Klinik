<?php

namespace App\Http\Controllers\Transactions;

use App\Enums\DocumentStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\ReverseTransactionRequest;
use App\Http\Requests\Transactions\StoreGoodsReceiptRequest;
use App\Http\Requests\Transactions\UpdateGoodsReceiptRequest;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\GoodsReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoodsReceiptController extends Controller
{
    public function __construct(
        private readonly GoodsReceiptService $goodsReceiptService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', GoodsReceipt::class);

        $search = trim((string) $request->input('search', ''));
        $supplierId = $request->input('supplier_id');
        $status = (string) $request->input('status', 'all');
        $dateFrom = (string) $request->input('date_from', '');
        $dateTo = (string) $request->input('date_to', '');
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);

        $allowedSorts = ['receipt_number', 'receipt_date', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'receipt_date';
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $warehouse = Warehouse::defaultActive();

        $query = GoodsReceipt::query()
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->whereHas('items.item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
            ->with([
                'supplier:id,code,name',
                'creator:id,name',
                'poster:id,name',
                'items.item:id,sku,name,base_unit_id,track_batch,track_expiry',
                'items.item.baseUnit:id,code,name',
                'items.inputUnit:id,code,name,allow_decimal',
                'items.storageLocation:id,code,name',
                'items.batch:id,batch_number,expiry_date',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(receipt_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(supplier_invoice_no, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(source_name, \'\')) LIKE ?', [$pattern])
                    ->orWhereHas('supplier', fn ($sq) => $sq->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            });
        }

        if ($supplierId !== null && $supplierId !== '' && is_numeric($supplierId)) {
            $query->where('supplier_id', (int) $supplierId);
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
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (GoodsReceipt $r) => [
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
                'total_value' => $r->items->reduce(function (?float $carry, $line): ?float {
                    if ($line->unit_cost === null) {
                        return $carry;
                    }

                    return ($carry ?? 0.0) + ((float) $line->base_qty * (float) $line->unit_cost);
                }, null),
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
            ]);

        $suppliers = Supplier::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $stockByItem = $warehouse
            ? StockBalance::query()
                ->where('warehouse_id', $warehouse->id)
                ->select('item_id', DB::raw('SUM(qty_on_hand) as total_qty'))
                ->groupBy('item_id')
                ->pluck('total_qty', 'item_id')
            : collect();

        $items = Item::query()
            ->active()
            ->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->with([
                'baseUnit:id,code,name,allow_decimal',
                'unitConversions' => fn ($q) => $q->where('is_active', true)->with('fromUnit:id,code,name,allow_decimal'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Item $item) => [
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
                        'allow_decimal' => $item->baseUnit->allow_decimal,
                        'conversion_factor' => 1.0,
                    ] : null,
                    ...$item->unitConversions->map(fn ($c) => $c->fromUnit ? [
                        'id' => $c->fromUnit->id,
                        'code' => $c->fromUnit->code,
                        'name' => $c->fromUnit->name,
                        'allow_decimal' => $c->fromUnit->allow_decimal,
                        'conversion_factor' => (float) $c->conversion_factor,
                    ] : null)->all(),
                ])->filter()->unique('id')->values()->all(),
            ]);

        $lowStockItems = $items
            ->filter(fn (array $item) => $item['available_stock'] <= 0 || ($item['min_stock'] > 0 && $item['available_stock'] <= $item['min_stock']))
            ->sortBy('available_stock')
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

        $storageLocations = $warehouse
            ? StorageLocation::activeSummaryCached($warehouse->id)
            : [];

        return Inertia::render('Transactions/GoodsReceipts/Index', [
            'receipts' => $receipts,
            'suppliers' => $suppliers,
            'items' => $items,
            'lowStockItems' => $lowStockItems,
            'storageLocations' => $storageLocations,
            'unitCostOptional' => (bool) SystemSetting::getValue('unit_cost_optional', true),
            'filters' => [
                'search' => $search,
                'supplier_id' => $supplierId ? (int) $supplierId : null,
                'status' => $status,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StoreGoodsReceiptRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $postNow = $request->boolean('post_now');

        if ($postNow && ! $actor->can('goods_receipts.post')) {
            abort(403, 'Anda tidak memiliki izin untuk memposting dokumen barang masuk.');
        }

        $receipt = DB::transaction(function () use ($validated, $request, $actor, $postNow): GoodsReceipt {
            $created = $this->goodsReceiptService->createDraft(
                $validated,
                $request->file('attachment'),
                $actor
            );

            if ($postNow) {
                return $this->goodsReceiptService->post(
                    $created,
                    $actor,
                    $validated['idempotency_key'] ?? null
                );
            }

            return $created;
        });

        return back()->with(
            'success',
            $postNow
                ? "Barang masuk {$receipt->receipt_number} berhasil diposting dan stok telah diperbarui."
                : "Draft barang masuk {$receipt->receipt_number} berhasil disimpan."
        );
    }

    public function update(UpdateGoodsReceiptRequest $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        if ($this->isPureClinicSupplyReceipt($goodsReceipt)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $updated = $this->goodsReceiptService->updateDraft(
                $goodsReceipt,
                $request->validated(),
                $request->file('attachment'),
                $actor
            );
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Catatan ambil stok {$updated->receipt_number} berhasil diperbarui.");
    }

    public function post(Request $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        Gate::authorize('goods_receipts.post');

        if ($this->isPureClinicSupplyReceipt($goodsReceipt)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = $request->input('idempotency_key');

        try {
            $posted = $this->goodsReceiptService->post(
                $goodsReceipt,
                $actor,
                is_string($idempotencyKey) ? $idempotencyKey : null
            );
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Barang masuk {$posted->receipt_number} berhasil diposting.");
    }

    public function reverse(ReverseTransactionRequest $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        Gate::authorize('reverse', $goodsReceipt);

        if ($this->isPureClinicSupplyReceipt($goodsReceipt)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $reversed = $this->goodsReceiptService->reverse(
                $goodsReceipt,
                (string) $request->validated('reason'),
                $actor
            );
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Dokumen {$reversed->receipt_number} berhasil dibatalkan (reversal).");
    }

    public function destroy(Request $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        Gate::authorize('delete', $goodsReceipt);

        if ($this->isPureClinicSupplyReceipt($goodsReceipt)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->goodsReceiptService->deleteDraft($goodsReceipt, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Catatan ambil stok berhasil dihapus.');
    }

    public function downloadAttachment(GoodsReceipt $goodsReceipt): StreamedResponse
    {
        Gate::authorize('view', $goodsReceipt);

        if (! $goodsReceipt->attachment_path || ! Storage::disk('local')->exists($goodsReceipt->attachment_path)) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        $extension = pathinfo($goodsReceipt->attachment_path, PATHINFO_EXTENSION);
        $downloadName = $goodsReceipt->receipt_number.($extension ? ".{$extension}" : '');

        return Storage::disk('local')->download($goodsReceipt->attachment_path, $downloadName);
    }

    private function isPureClinicSupplyReceipt(GoodsReceipt $receipt): bool
    {
        return $receipt->items()->exists()
            && $receipt->items()
                ->whereHas('item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
                ->doesntExist();
    }
}
