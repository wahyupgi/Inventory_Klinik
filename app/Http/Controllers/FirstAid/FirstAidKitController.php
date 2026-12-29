<?php

namespace App\Http\Controllers\FirstAid;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\FirstAid\StoreFirstAidInspectionRequest;
use App\Http\Requests\FirstAid\StoreFirstAidKitRequest;
use App\Http\Requests\FirstAid\StoreFirstAidRefillRequest;
use App\Http\Requests\FirstAid\UpdateFirstAidKitRequest;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\StockBalance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FirstAid\FirstAidKitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FirstAidKitController extends Controller
{
    public function __construct(
        private readonly FirstAidKitService $firstAidKitService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('first_aid_kits.view');

        $search = trim((string) $request->input('search', ''));
        $statusFilter = (string) $request->input('status', 'all');
        $showInactive = $request->boolean('show_inactive');

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id;
        $todayStr = today()->toDateString();

        $usableStockByItem = collect();
        if ($warehouseId) {
            $batchStock = ItemBatch::query()
                ->where('warehouse_id', $warehouseId)
                ->where('status', BatchStatus::ACTIVE->value)
                ->where('qty_remaining', '>', 0)
                ->where(function ($q) use ($todayStr): void {
                    $q->whereNull('expiry_date')
                        ->orWhereDate('expiry_date', '>=', $todayStr);
                })
                ->select('item_id', DB::raw('SUM(qty_remaining) as total_qty'))
                ->groupBy('item_id')
                ->pluck('total_qty', 'item_id');

            $nonBatchStock = StockBalance::query()
                ->where('warehouse_id', $warehouseId)
                ->whereNull('batch_id')
                ->select('item_id', DB::raw('SUM(qty_on_hand) as total_qty'))
                ->groupBy('item_id')
                ->pluck('total_qty', 'item_id');

            $usableStockByItem = $batchStock->union($nonBatchStock);
        }

        $allKits = FirstAidKit::query()
            ->with([
                'lastChecker:id,name',
                'items.item:id,sku,name,base_unit_id,track_expiry',
                'items.item.baseUnit:id,code,name',
                'inspections' => fn ($q) => $q
                    ->with(['inspector:id,name', 'items.item:id,name,base_unit_id', 'items.item.baseUnit:id,code'])
                    ->orderByDesc('inspected_at')
                    ->orderByDesc('id')
                    ->limit(10),
                'refills' => fn ($q) => $q
                    ->with(['refiller:id,name', 'goodsIssue:id,issue_number,status', 'goodsIssue.items.item:id,name,base_unit_id', 'goodsIssue.items.item.baseUnit:id,code'])
                    ->orderByDesc('refilled_at')
                    ->orderByDesc('id')
                    ->limit(10),
            ])
            ->withExists(['inspections', 'refills'])
            ->orderBy('code')
            ->get();

        $mappedAll = $allKits->map(function (FirstAidKit $kit) use ($usableStockByItem): array {
            $shortageCount = 0;
            $items = $kit->items->map(function (FirstAidKitItem $line) use ($usableStockByItem, &$shortageCount): array {
                $standardQty = (float) $line->standard_qty;
                $currentQty = (float) $line->current_qty;
                $shortage = max(0, $standardQty - $currentQty);
                if ($shortage > 0) {
                    $shortageCount++;
                }

                return [
                    'id' => $line->id,
                    'item_id' => $line->item_id,
                    'item_name' => $line->item?->name ?? 'Barang',
                    'base_unit_id' => $line->item?->base_unit_id,
                    'base_unit_code' => $line->item?->baseUnit?->code ?? '',
                    'track_expiry' => (bool) $line->item?->track_expiry,
                    'standard_qty' => $standardQty,
                    'current_qty' => $currentQty,
                    'shortage_qty' => $shortage,
                    'nearest_expiry_date' => $line->nearest_expiry_date?->toDateString(),
                    'clinic_available_stock' => (float) ($usableStockByItem->get($line->item_id) ?? 0),
                ];
            })->values()->all();

            $isOverdue = $kit->isOverdueForCheck();
            $needsRefill = $shortageCount > 0 || $kit->last_condition === 'needs_refill';
            $nextCheckDate = $kit->last_checked_at
                ? $kit->last_checked_at->copy()->startOfDay()->addDays(max(1, (int) $kit->check_interval_days))->toDateString()
                : null;

            return [
                'id' => $kit->id,
                'code' => $kit->code,
                'name' => $kit->name,
                'location' => $kit->location,
                'pic_name' => $kit->pic_name,
                'kit_type' => $kit->kit_type,
                'check_interval_days' => (int) $kit->check_interval_days,
                'last_checked_at' => $kit->last_checked_at?->toIso8601String(),
                'last_checked_by_name' => $kit->lastChecker?->name,
                'next_check_date' => $nextCheckDate,
                'last_condition' => $kit->last_condition,
                'notes' => $kit->notes,
                'is_active' => $kit->is_active,
                'is_overdue' => $isOverdue,
                'needs_refill' => $needsRefill,
                'shortage_count' => $shortageCount,
                'has_history' => (bool) ($kit->inspections_exists || $kit->refills_exists),
                'items' => $items,
                'recent_inspections' => $kit->inspections->map(fn ($insp) => [
                    'id' => $insp->id,
                    'inspected_at' => $insp->inspected_at?->toDateString(),
                    'inspector_name' => $insp->inspector?->name ?? 'Sistem',
                    'box_condition' => $insp->box_condition,
                    'seal_intact' => (bool) $insp->seal_intact,
                    'notes' => $insp->notes,
                    'items' => $insp->items->map(fn ($il) => [
                        'id' => $il->id,
                        'item_name' => $il->item?->name ?? 'Barang',
                        'base_unit_code' => $il->item?->baseUnit?->code ?? '',
                        'standard_qty' => (float) $il->standard_qty,
                        'actual_qty' => (float) $il->actual_qty,
                        'shortage_qty' => (float) $il->shortage_qty,
                        'expired_or_damaged_qty' => (float) $il->expired_or_damaged_qty,
                        'notes' => $il->notes,
                    ])->values()->all(),
                ])->values()->all(),
                'recent_refills' => $kit->refills->map(fn ($refill) => [
                    'id' => $refill->id,
                    'refilled_at' => $refill->refilled_at?->toDateString(),
                    'refiller_name' => $refill->refiller?->name ?? 'Sistem',
                    'issue_number' => $refill->goodsIssue?->issue_number,
                    'notes' => $refill->notes,
                    'items' => $refill->goodsIssue?->items->map(fn ($giLine) => [
                        'id' => $giLine->id,
                        'item_name' => $giLine->item?->name ?? 'Barang',
                        'base_unit_code' => $giLine->item?->baseUnit?->code ?? '',
                        'qty' => (float) $giLine->base_qty,
                    ])->values()->all() ?? [],
                ])->values()->all(),
            ];
        });

        $activeKits = $mappedAll->where('is_active', true);
        $summary = [
            'total_kits' => $activeKits->count(),
            'needs_check' => $activeKits->where('is_overdue', true)->count(),
            'needs_refill' => $activeKits->filter(fn (array $k) => $k['needs_refill'] || $k['last_condition'] === 'damaged')->count(),
        ];

        $filteredKits = $mappedAll
            ->when(! $showInactive, fn ($c) => $c->where('is_active', true))
            ->when($search !== '', function ($c) use ($search) {
                $needle = mb_strtolower($search);

                return $c->filter(fn (array $k) => str_contains(mb_strtolower($k['code']), $needle)
                    || str_contains(mb_strtolower($k['name']), $needle)
                    || str_contains(mb_strtolower($k['location']), $needle)
                    || str_contains(mb_strtolower((string) $k['pic_name']), $needle));
            })
            ->when($statusFilter === 'needs_check', fn ($c) => $c->where('is_overdue', true))
            ->when($statusFilter === 'needs_refill', fn ($c) => $c->filter(fn (array $k) => $k['needs_refill'] || $k['last_condition'] === 'damaged'))
            ->when($statusFilter === 'good', fn ($c) => $c->filter(fn (array $k) => ! $k['is_overdue'] && ! $k['needs_refill'] && $k['last_condition'] === 'good'))
            ->values()
            ->all();

        $availableItems = Item::query()
            ->active()
            ->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->with('baseUnit:id,code,name')
            ->orderBy('name')
            ->get()
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'base_unit_id' => $item->base_unit_id,
                'base_unit_code' => $item->baseUnit?->code ?? '',
                'track_expiry' => (bool) $item->track_expiry,
                'available_stock' => (float) ($usableStockByItem->get($item->id) ?? 0),
            ])
            ->all();

        return Inertia::render('FirstAid/Index', [
            'kits' => $filteredKits,
            'summary' => $summary,
            'availableItems' => $availableItems,
            'defaultCheckInterval' => (int) SystemSetting::getValue('p3k_check_interval_days', 30),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'show_inactive' => $showInactive,
            ],
        ]);
    }

    public function store(StoreFirstAidKitRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kit = $this->firstAidKitService->createKit($request->validated(), $actor);

        return back()->with('success', "Kotak P3K {$kit->name} ({$kit->code}) berhasil ditambahkan.");
    }

    public function update(UpdateFirstAidKitRequest $request, FirstAidKit $firstAidKit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kit = $this->firstAidKitService->updateKit($firstAidKit, $request->validated(), $actor);

        return back()->with('success', "Data kotak P3K {$kit->name} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, FirstAidKit $firstAidKit): RedirectResponse
    {
        Gate::authorize('first_aid_kits.manage');

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->firstAidKitService->toggleStatus($firstAidKit, $actor);

        return back()->with(
            'success',
            $updated->is_active ? "Kotak P3K {$updated->name} diaktifkan kembali." : "Kotak P3K {$updated->name} dinonaktifkan."
        );
    }

    public function destroy(Request $request, FirstAidKit $firstAidKit): RedirectResponse
    {
        Gate::authorize('first_aid_kits.manage');

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->firstAidKitService->deleteKit($firstAidKit, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Kotak P3K berhasil dihapus.');
    }

    public function forceDestroy(Request $request, FirstAidKit $firstAidKit): RedirectResponse
    {
        Gate::authorize('first_aid_kits.manage');

        /** @var User $actor */
        $actor = $request->user();
        $name = $firstAidKit->name;

        $this->firstAidKitService->forceDeleteKit($firstAidKit, $actor);

        return back()->with('success', "Kotak P3K \"{$name}\" beserta riwayatnya berhasil dihapus.");
    }

    public function inspect(StoreFirstAidInspectionRequest $request, FirstAidKit $firstAidKit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->firstAidKitService->recordInspection($firstAidKit, $request->validated(), $actor);

        return back()->with('success', "Hasil cek rutin {$firstAidKit->name} berhasil disimpan.");
    }

    public function refill(StoreFirstAidRefillRequest $request, FirstAidKit $firstAidKit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $refill = $this->firstAidKitService->refillKit($firstAidKit, $request->validated(), $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with(
            'success',
            "Isi ulang {$firstAidKit->name} selesai! Stok klinik otomatis dikurangi ({$refill->goodsIssue->issue_number})."
        );
    }
}
