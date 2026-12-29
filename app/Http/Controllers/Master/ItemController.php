<?php

namespace App\Http\Controllers\Master;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreItemRequest;
use App\Http\Requests\Master\UpdateItemRequest;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\ItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function __construct(
        private readonly ItemService $itemService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Item::class);

        $search = trim((string) $request->input('search', ''));
        $itemType = (string) $request->input('item_type', '');
        $categoryId = $request->input('category_id');
        $status = (string) $request->input('status', 'all');
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);

        $allowedSorts = ['sku', 'name', 'min_stock', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'name';
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $warehouse = Warehouse::defaultActive();

        $stockSubquery = StockBalance::query()
            ->select('item_id', DB::raw('SUM(qty_on_hand) as total_stock'))
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->groupBy('item_id');

        $query = Item::query()
            ->select('items.*', DB::raw('COALESCE(sb.total_stock, 0) as total_stock'))
            ->leftJoinSub($stockSubquery, 'sb', 'sb.item_id', '=', 'items.id')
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
                'unitConversions.fromUnit:id,code,name',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(items.barcode, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(items.generic_name, \'\')) LIKE ?', [$pattern]);
            });
        }

        if ($itemType !== '' && ItemType::tryFrom($itemType) !== null) {
            $query->where('items.item_type', $itemType);
        }

        if ($categoryId !== null && $categoryId !== '' && is_numeric($categoryId)) {
            $query->where('items.category_id', (int) $categoryId);
        }

        if ($status === 'active') {
            $query->where('items.is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('items.is_active', false);
        }

        $items = $query
            ->orderBy("items.{$sortBy}", $sortDir)
            ->orderBy('items.id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Item $item) => [
                'id' => $item->id,
                'sku' => $item->sku,
                'barcode' => $item->barcode,
                'name' => $item->name,
                'generic_name' => $item->generic_name,
                'category_id' => $item->category_id,
                'category' => $item->category ? [
                    'id' => $item->category->id,
                    'code' => $item->category->code,
                    'name' => $item->category->name,
                    'item_type' => $item->category->item_type->value,
                ] : null,
                'base_unit_id' => $item->base_unit_id,
                'base_unit' => $item->baseUnit ? [
                    'id' => $item->baseUnit->id,
                    'code' => $item->baseUnit->code,
                    'name' => $item->baseUnit->name,
                    'allow_decimal' => $item->baseUnit->allow_decimal,
                ] : null,
                'item_type' => $item->item_type->value,
                'track_batch' => $item->track_batch,
                'track_expiry' => $item->track_expiry,
                'min_stock' => (float) $item->min_stock,
                'max_stock' => $item->max_stock !== null ? (float) $item->max_stock : null,
                'total_stock' => (float) ($item->getAttribute('total_stock') ?? 0),
                'storage_requirement' => $item->storage_requirement,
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
                'unit_conversions' => $item->unitConversions->map(fn ($conv) => [
                    'id' => $conv->id,
                    'from_unit_id' => $conv->from_unit_id,
                    'from_unit_code' => $conv->fromUnit?->code,
                    'from_unit_name' => $conv->fromUnit?->name,
                    'conversion_factor' => (float) $conv->conversion_factor,
                ])->values()->all(),
            ]);

        $categories = ItemCategory::activeOptionsCached();
        $units = Unit::activeOptionsCached();

        $skuSuggestions = Cache::remember(
            Item::SKU_SUGGESTIONS_CACHE_KEY,
            300,
            fn (): array => [
                ItemType::MEDICINE->value => $this->itemService->generateNextSku(ItemType::MEDICINE),
                ItemType::BMHP->value => $this->itemService->generateNextSku(ItemType::BMHP),
                ItemType::EQUIPMENT->value => $this->itemService->generateNextSku(ItemType::EQUIPMENT),
                ItemType::CLINIC_SUPPLY->value => $this->itemService->generateNextSku(ItemType::CLINIC_SUPPLY),
            ]
        );

        return Inertia::render('Master/Items/Index', [
            'items' => $items,
            'categories' => $categories,
            'units' => $units,
            'skuSuggestions' => $skuSuggestions,
            'filters' => [
                'search' => $search,
                'item_type' => $itemType,
                'category_id' => $categoryId ? (int) $categoryId : null,
                'status' => $status,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StoreItemRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->itemService->create($request->validated(), $actor);

        return back()->with('success', 'Barang baru berhasil ditambahkan.');
    }

    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->itemService->update($item, $request->validated(), $actor);

        return back()->with('success', 'Data barang berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('deactivate', $item);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->itemService->toggleStatus($item, $actor);

        return back()->with(
            'success',
            $updated->is_active ? 'Barang diaktifkan kembali.' : 'Barang berhasil dinonaktifkan.'
        );
    }

    public function destroy(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->itemService->delete($item, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Barang berhasil dihapus.');
    }

    public function forceDestroy(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('forceDelete', $item);

        /** @var User $actor */
        $actor = $request->user();
        $name = $item->name;

        $this->itemService->forceDelete($item, $actor);

        return back()->with('success', "Barang \"{$name}\" beserta seluruh data terkait berhasil dihapus.");
    }
}
