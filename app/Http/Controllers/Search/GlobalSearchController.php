<?php

namespace App\Http\Controllers\Search;

use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Models\FirstAidKit;
use App\Models\GoodsIssue;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PatientVisit;
use App\Models\StorageLocation;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $queryText = trim((string) $request->input('q', ''));
        $user = $request->user();

        if (! $user || mb_strlen($queryText) < 2) {
            return response()->json([
                'items' => [],
                'suppliers' => [],
                'categories' => [],
                'locations' => [],
                'receipts' => [],
                'issues' => [],
                'first_aid_kits' => [],
                'patient_visits' => [],
            ]);
        }

        $pattern = '%'.mb_strtolower($queryText).'%';

        $items = $user->can('items.view')
            ? Item::query()
                ->with(['category:id,name', 'baseUnit:id,code'])
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(sku) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(generic_name, \'\')) LIKE ?', [$pattern]);
                })
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->map(fn (Item $item) => [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'subtitle' => trim(($item->category?->name ?? '').' • '.($item->baseUnit?->code ?? '')),
                    'url' => $item->item_type === ItemType::CLINIC_SUPPLY
                        ? route('master.clinic-supplies.index', ['tab' => 'stocks', 'search' => $item->sku])
                        : route('inventory.stocks.index', ['search' => $item->sku]),
                ])
                ->all()
            : [];

        $suppliers = $user->can('suppliers.view')
            ? Supplier::query()
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(contact_person, \'\')) LIKE ?', [$pattern]);
                })
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->map(fn (Supplier $s) => [
                    'id' => $s->id,
                    'code' => $s->code,
                    'name' => $s->name,
                    'subtitle' => $s->contact_person ?: ($s->phone ?: $s->code),
                    'url' => route('master.suppliers.index', ['search' => $s->code]),
                ])
                ->all()
            : [];

        $categories = $user->can('categories.view')
            ? ItemCategory::query()
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$pattern]);
                })
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->map(fn (ItemCategory $c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'subtitle' => $c->item_type->label(),
                    'url' => route('master.categories.index', ['search' => $c->code]),
                ])
                ->all()
            : [];

        $locations = $user->can('warehouses.view')
            ? StorageLocation::query()
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$pattern]);
                })
                ->orderBy('code')
                ->limit(5)
                ->get()
                ->map(fn (StorageLocation $loc) => [
                    'id' => $loc->id,
                    'code' => $loc->code,
                    'name' => $loc->name,
                    'subtitle' => $loc->zone_type ?: 'Umum',
                    'url' => route('master.warehouses.index', ['search' => $loc->code]),
                ])
                ->all()
            : [];

        $receipts = $user->can('goods_receipts.view')
            ? GoodsReceipt::query()
                ->with(['supplier:id,name', 'items.item:id,item_type'])
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(receipt_number) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(supplier_invoice_no, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(source_name, '')) LIKE ?", [$pattern]);
                })
                ->orderByDesc('receipt_date')
                ->limit(5)
                ->get()
                ->map(function (GoodsReceipt $r): array {
                    $isPureClinicSupply = $r->items->isNotEmpty()
                        && $r->items->every(fn ($line): bool => $line->item?->item_type === ItemType::CLINIC_SUPPLY);
                    $source = $r->source_name ?: ($r->supplier?->name ?? 'Gudang Umum');

                    return [
                        'id' => $r->id,
                        'code' => $r->receipt_number,
                        'name' => $r->receipt_number,
                        'subtitle' => $isPureClinicSupply
                            ? "Barang Klinik • {$source} • {$r->status->label()}"
                            : "{$source} • {$r->status->label()}",
                        'url' => $isPureClinicSupply
                            ? route('master.clinic-supplies.index', ['tab' => 'history', 'direction' => 'in', 'search' => $r->receipt_number])
                            : route('transactions.goods-receipts.index', ['search' => $r->receipt_number]),
                    ];
                })
                ->all()
            : [];

        $issues = $user->can('goods_issues.view')
            ? GoodsIssue::query()
                ->with(['items.item:id,item_type', 'patientVisit:id,goods_issue_id'])
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(issue_number) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(recipient_unit, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(reference_code, \'\')) LIKE ?', [$pattern]);
                })
                ->orderByDesc('issue_date')
                ->limit(5)
                ->get()
                ->map(function (GoodsIssue $i): array {
                    $isPureClinicSupply = $i->issue_type !== IssueType::P3K_REFILL
                        && $i->patientVisit === null
                        && $i->items->isNotEmpty()
                        && $i->items->every(fn ($line): bool => $line->item?->item_type === ItemType::CLINIC_SUPPLY);
                    $dest = $i->recipient_unit ?: $i->issue_type->label();

                    return [
                        'id' => $i->id,
                        'code' => $i->issue_number,
                        'name' => $i->issue_number,
                        'subtitle' => $isPureClinicSupply
                            ? "Barang Klinik • {$dest} • {$i->status->label()}"
                            : "{$dest} • {$i->status->label()}",
                        'url' => $isPureClinicSupply
                            ? route('master.clinic-supplies.index', ['tab' => 'history', 'direction' => 'out', 'search' => $i->issue_number])
                            : route('transactions.goods-issues.index', ['search' => $i->issue_number]),
                    ];
                })
                ->all()
            : [];

        $firstAidKits = $user->can('first_aid_kits.view')
            ? FirstAidKit::query()
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(location) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(pic_name, '')) LIKE ?", [$pattern]);
                })
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->map(fn (FirstAidKit $kit) => [
                    'id' => $kit->id,
                    'code' => $kit->code,
                    'name' => $kit->name,
                    'subtitle' => $kit->location,
                    'url' => route('first-aid-kits.index', ['search' => $kit->code]),
                ])
                ->all()
            : [];

        $patientVisits = $user->can('patient_visits.view')
            ? PatientVisit::query()
                ->where(function ($q) use ($pattern): void {
                    $q->whereRaw('LOWER(visit_number) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(employee_name) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(employee_id_number, '')) LIKE ?", [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(department, '')) LIKE ?", [$pattern])
                        ->orWhereRaw('LOWER(complaint) LIKE ?', [$pattern]);
                })
                ->orderByDesc('visit_date')
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->map(fn (PatientVisit $v) => [
                    'id' => $v->id,
                    'code' => $v->visit_number,
                    'name' => $v->employee_name,
                    'subtitle' => trim(($v->department ? "{$v->department} • " : '').$v->complaint),
                    'url' => route('patient-visits.index', ['search' => $v->visit_number]),
                ])
                ->all()
            : [];

        return response()->json([
            'items' => $items,
            'suppliers' => $suppliers,
            'categories' => $categories,
            'locations' => $locations,
            'receipts' => $receipts,
            'issues' => $issues,
            'first_aid_kits' => $firstAidKits,
            'patient_visits' => $patientVisits,
        ]);
    }
}
