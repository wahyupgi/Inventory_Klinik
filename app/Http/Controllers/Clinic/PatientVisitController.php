<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientVisitRequest;
use App\Http\Requests\Clinic\UpdatePatientVisitRequest;
use App\Models\Department;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PatientVisit;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Clinic\PatientVisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientVisitController extends Controller
{
    public function __construct(
        private readonly PatientVisitService $patientVisitService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('patient_visits.view');

        $search = trim((string) $request->input('search', ''));
        $department = trim((string) $request->input('department', ''));
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);

        $query = PatientVisit::query()
            ->with([
                'handler:id,name',
                'goodsIssue:id,issue_number',
                'items.item:id,sku,name,base_unit_id',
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
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (PatientVisit $v) => [
                'id' => $v->id,
                'visit_number' => $v->visit_number,
                'visit_date' => $v->visit_date?->toDateString(),
                'check_in_time' => $v->check_in_time,
                'check_out_time' => $v->check_out_time,
                'employee_name' => $v->employee_name,
                'employee_id_number' => $v->employee_id_number,
                'department' => $v->department,
                'complaint' => $v->complaint,
                'treatment_notes' => $v->treatment_notes,
                'goods_issue_id' => $v->goods_issue_id,
                'goods_issue_number' => $v->goodsIssue?->issue_number,
                'handler_name' => $v->handler?->name ?? 'Sistem',
                'items_count' => $v->items->count(),
                'items' => $v->items->map(fn ($line) => [
                    'id' => $line->id,
                    'item_id' => $line->item_id,
                    'item_name' => $line->item?->name ?? 'Barang',
                    'base_unit_code' => $line->item?->baseUnit?->code ?? '',
                    'input_unit_id' => $line->input_unit_id ?? $line->item?->base_unit_id,
                    'input_unit_code' => $line->inputUnit?->code ?? $line->item?->baseUnit?->code ?? '',
                    'input_qty' => (float) ($line->input_qty ?? $line->qty),
                    'conversion_factor' => (float) ($line->conversion_factor ?? 1),
                    'qty' => (float) $line->qty,
                    'dosage_notes' => $line->dosage_notes,
                ])->values()->all(),
            ]);

        $todayStr = today()->toDateString();
        $monthStartStr = today()->startOfMonth()->toDateString();
        $monthEndStr = today()->endOfMonth()->toDateString();

        $summary = [
            'today_count' => PatientVisit::query()->whereDate('visit_date', $todayStr)->count(),
            'month_count' => PatientVisit::query()
                ->whereDate('visit_date', '>=', $monthStartStr)
                ->whereDate('visit_date', '<=', $monthEndStr)
                ->count(),
            'with_medicine_count' => PatientVisit::query()
                ->whereDate('visit_date', '>=', $monthStartStr)
                ->whereDate('visit_date', '<=', $monthEndStr)
                ->whereHas('items')
                ->count(),
        ];

        $managedDepartments = Department::query()
            ->active()
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $historicalDepartments = PatientVisit::query()
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->values()
            ->all();

        $departments = collect(array_merge($managedDepartments, $historicalDepartments))
            ->unique()
            ->sort(fn (string $a, string $b) => strcasecmp($a, $b))
            ->values()
            ->all();

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id;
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

        $availableItems = Item::query()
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
                'name' => $item->name,
                'base_unit_id' => $item->base_unit_id,
                'base_unit_code' => $item->baseUnit?->code ?? '',
                'available_stock' => (float) ($usableStockByItem->get($item->id) ?? 0),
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
            ])
            ->all();

        return Inertia::render('Clinic/PatientVisits/Index', [
            'visits' => $visits,
            'summary' => $summary,
            'departments' => $departments,
            'departmentOptions' => $managedDepartments,
            'availableItems' => $availableItems,
            'filters' => [
                'search' => $search,
                'department' => $department,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StorePatientVisitRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $visit = $this->patientVisitService->createVisit($request->validated(), $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        $message = $visit->goods_issue_id
            ? "Kunjungan {$visit->employee_name} ({$visit->visit_number}) dicatat dan stok obat otomatis berkurang."
            : "Kunjungan {$visit->employee_name} ({$visit->visit_number}) berhasil dicatat.";

        return back()->with('success', $message);
    }

    public function update(UpdatePatientVisitRequest $request, PatientVisit $patientVisit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $updated = $this->patientVisitService->updateVisit($patientVisit, $request->validated(), $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Data kunjungan {$updated->employee_name} ({$updated->visit_number}) berhasil diperbarui.");
    }

    public function checkOut(Request $request, PatientVisit $patientVisit): RedirectResponse
    {
        Gate::authorize('patient_visits.manage');

        $validated = $request->validate(
            [
                'check_out_time' => ['nullable', 'date_format:H:i'],
            ],
            [
                'check_out_time.date_format' => 'Format jam keluar harus HH:MM (contoh: 09:15).',
            ]
        );

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->patientVisitService->recordCheckOut(
            $patientVisit,
            $validated['check_out_time'] ?? null,
            $actor
        );

        return back()->with('success', "Jam keluar {$updated->employee_name} dicatat pukul {$updated->check_out_time}.");
    }

    public function destroy(Request $request, PatientVisit $patientVisit): RedirectResponse
    {
        Gate::authorize('patient_visits.manage');

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->patientVisitService->deleteVisit($patientVisit, $actor);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Catatan kunjungan berhasil dihapus dan stok obat (jika ada) telah dikembalikan.');
    }
}
