<?php

namespace App\Http\Controllers\Transactions;

use App\Enums\BatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\ReverseTransactionRequest;
use App\Http\Requests\Transactions\StoreGoodsIssueRequest;
use App\Http\Requests\Transactions\UpdateGoodsIssueRequest;
use App\Models\GoodsIssue;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\GoodsIssueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GoodsIssueController extends Controller
{
    public function __construct(
        private readonly GoodsIssueService $goodsIssueService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', GoodsIssue::class);

        $search = trim((string) $request->input('search', ''));
        $issueType = (string) $request->input('issue_type', '');
        $status = (string) $request->input('status', 'all');
        $dateFrom = (string) $request->input('date_from', '');
        $dateTo = (string) $request->input('date_to', '');
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);

        $allowedSorts = ['issue_number', 'issue_date', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'issue_date';
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $warehouse = Warehouse::defaultActive();

        $query = GoodsIssue::query()
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->whereHas('items.item', fn ($q) => $q->where('item_type', '!=', ItemType::CLINIC_SUPPLY->value))
            ->with([
                'creator:id,name',
                'poster:id,name',
                'firstAidKit:id,code,name,location',
                'items.item:id,sku,name,base_unit_id,track_batch,track_expiry',
                'items.item.baseUnit:id,code,name',
                'items.inputUnit:id,code,name,allow_decimal',
                'items.batch:id,batch_number,expiry_date,status',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(issue_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(recipient_unit, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(reference_code, \'\')) LIKE ?', [$pattern]);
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
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (GoodsIssue $issue) => [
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
                'items' => $issue->items->map(fn ($line) => [
                    'id' => $line->id,
                    'item_id' => $line->item_id,
                    'item_sku' => $line->item?->sku,
                    'item_name' => $line->item?->name,
                    'base_unit_code' => $line->item?->baseUnit?->code,
                    'batch_id' => $line->batch_id,
                    'batch_number' => $line->batch?->batch_number,
                    'expiry_date' => $line->batch?->expiry_date?->toDateString(),
                    'input_unit_id' => $line->input_unit_id,
                    'input_unit_code' => $line->inputUnit?->code,
                    'input_qty' => (float) $line->input_qty,
                    'conversion_factor' => (float) $line->conversion_factor,
                    'base_qty' => (float) $line->base_qty,
                    'unit_cost' => $line->unit_cost !== null ? (float) $line->unit_cost : null,
                ])->values()->all(),
            ]);

        $stockByItem = $warehouse
            ? StockBalance::query()
                ->where('warehouse_id', $warehouse->id)
                ->select('item_id', DB::raw('SUM(qty_on_hand) as total_qty'))
                ->groupBy('item_id')
                ->pluck('total_qty', 'item_id')
            : collect();

        $expiredStockByItem = $warehouse
            ? ItemBatch::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('qty_remaining', '>', 0)
                ->where(function ($q): void {
                    $q->where('status', BatchStatus::EXPIRED->value)
                        ->orWhere(function ($sq): void {
                            $sq->whereNotNull('expiry_date')
                                ->whereDate('expiry_date', '<', today());
                        });
                })
                ->select('item_id', DB::raw('SUM(qty_remaining) as total_qty'))
                ->groupBy('item_id')
                ->pluck('total_qty', 'item_id')
            : collect();

        $availableBatches = $warehouse
            ? ItemBatch::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('qty_remaining', '>', 0)
                ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('expiry_date')
                ->orderBy('received_date')
                ->orderBy('id')
                ->get()
                ->groupBy('item_id')
                ->map(fn ($group) => $group->map(fn (ItemBatch $b) => [
                    'id' => $b->id,
                    'item_id' => $b->item_id,
                    'batch_number' => $b->batch_number,
                    'expiry_date' => $b->expiry_date?->toDateString(),
                    'qty_remaining' => (float) $b->qty_remaining,
                    'status' => $b->status->value,
                    'is_expired' => $b->isExpired() || $b->status === BatchStatus::EXPIRED,
                ])->values()->all())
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
                'expired_stock' => (float) ($expiredStockByItem->get($item->id) ?? 0),
                'batches' => $availableBatches->get($item->id, []),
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

        return Inertia::render('Transactions/GoodsIssues/Index', [
            'issues' => $issues,
            'items' => $items,
            'issueTypes' => collect(IssueType::cases())->map(fn (IssueType $t) => [
                'value' => $t->value,
                'label' => $t->label(),
                'allows_expired' => $t->allowsExpiredBatch(),
            ])->values()->all(),
            'filters' => [
                'search' => $search,
                'issue_type' => $issueType,
                'status' => $status,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StoreGoodsIssueRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $postNow = $request->boolean('post_now');

        if ($postNow && ! $actor->can('goods_issues.post')) {
            abort(403, 'Anda tidak memiliki izin untuk memposting dokumen barang keluar.');
        }

        $issue = DB::transaction(function () use ($validated, $actor, $postNow): GoodsIssue {
            $created = $this->goodsIssueService->createDraft($validated, $actor);

            if ($postNow) {
                return $this->goodsIssueService->post(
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
                ? "Barang keluar {$issue->issue_number} berhasil diposting dan stok telah diperbarui."
                : "Draft barang keluar {$issue->issue_number} berhasil disimpan."
        );
    }

    public function update(UpdateGoodsIssueRequest $request, GoodsIssue $goodsIssue): RedirectResponse
    {
        if ($this->isPureClinicSupplyIssue($goodsIssue)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $updated = $this->goodsIssueService->updateDraft($goodsIssue, $request->validated(), $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Catatan pemakaian {$updated->issue_number} berhasil diperbarui.");
    }

    public function post(Request $request, GoodsIssue $goodsIssue): RedirectResponse
    {
        Gate::authorize('goods_issues.post');

        if ($this->isPureClinicSupplyIssue($goodsIssue)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = $request->input('idempotency_key');

        try {
            $posted = $this->goodsIssueService->post(
                $goodsIssue,
                $actor,
                is_string($idempotencyKey) ? $idempotencyKey : null
            );
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Barang keluar {$posted->issue_number} berhasil diposting.");
    }

    public function reverse(ReverseTransactionRequest $request, GoodsIssue $goodsIssue): RedirectResponse
    {
        Gate::authorize('reverse', $goodsIssue);

        if ($this->isPureClinicSupplyIssue($goodsIssue)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $reversed = $this->goodsIssueService->reverse(
                $goodsIssue,
                (string) $request->validated('reason'),
                $actor
            );
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Dokumen {$reversed->issue_number} berhasil dibatalkan (reversal).");
    }

    public function destroy(Request $request, GoodsIssue $goodsIssue): RedirectResponse
    {
        Gate::authorize('delete', $goodsIssue);

        if ($this->isPureClinicSupplyIssue($goodsIssue)) {
            abort(404);
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->goodsIssueService->deleteDraft($goodsIssue, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Catatan pemakaian berhasil dihapus.');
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
