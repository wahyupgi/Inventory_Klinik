<?php

namespace Tests\Feature\Master;

use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Models\GoodsIssue;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClinicSupplyTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private ItemCategory $clinicCategory;

    private ItemCategory $medicineCategory;

    private Unit $pcs;

    private Unit $box;

    private Item $medicine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create(['name' => 'Ns. Rina']);
        $this->nurse->assignRole('perawat');

        $this->clinicCategory = ItemCategory::query()->where('code', 'CAT-KLINIK')->firstOrFail();
        $this->medicineCategory = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $this->pcs = Unit::query()->where('code', 'PCS')->firstOrFail();
        $this->box = Unit::query()->where('code', 'BOX')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $this->medicine = Item::query()->create([
            'sku' => 'OBT-CS-01',
            'name' => 'Paracetamol 500mg',
            'category_id' => $this->medicineCategory->id,
            'base_unit_id' => $tab->id,
            'item_type' => ItemType::MEDICINE->value,
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 10,
        ]);
    }

    public function test_index_renders_two_tab_layout_for_nurse_and_forbids_unauthorized_user(): void
    {
        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Master/ClinicSupplies/Index')
                ->where('tab', 'stocks')
                ->has('supplyStocks.data')
                ->has('history.data')
                ->has('categories')
                ->has('units')
                ->has('summary.month_in')
                ->has('summary.month_out')
            );

        // Legacy tabs map cleanly
        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index', ['tab' => 'in']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'history')
                ->where('filters.direction', 'in')
            );

        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index', ['tab' => 'out']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'history')
                ->where('filters.direction', 'out')
            );

        $unauthorized = User::factory()->create();
        $this->actingAs($unauthorized)
            ->get(route('master.clinic-supplies.index'))
            ->assertForbidden();
    }

    public function test_clinic_supply_stock_card_unified_history_and_unit_conversion_flow(): void
    {
        // 1. Create clinic supply item with 1 BOX = 10 PCS
        $this->actingAs($this->nurse)
            ->post(route('master.items.store'), [
                'name' => 'Salonpas Klinik',
                'category_id' => $this->clinicCategory->id,
                'base_unit_id' => $this->pcs->id,
                'item_type' => ItemType::CLINIC_SUPPLY->value,
                'min_stock' => 5,
                'track_expiry' => false,
                'unit_conversions' => [
                    ['from_unit_id' => $this->box->id, 'conversion_factor' => 10],
                ],
            ])
            ->assertSessionHas('success');

        $salonpas = Item::query()->where('name', 'Salonpas Klinik')->firstOrFail();

        // 2. Barang Masuk: 2 BOX (= 20 PCS)
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'notes' => 'Ambil bulanan',
                'items' => [
                    [
                        'item_id' => $salonpas->id,
                        'input_unit_id' => $this->box->id,
                        'input_qty' => 2,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $receipt = GoodsReceipt::query()->firstOrFail();

        // Edit Barang Masuk: 2 BOX -> 3 BOX (= 30 PCS)
        $this->actingAs($this->nurse)
            ->put(route('master.clinic-supplies.receipts.update', $receipt->id), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Pengadaan / Purchasing',
                'notes' => 'Koreksi jumlah',
                'items' => [
                    [
                        'item_id' => $salonpas->id,
                        'input_unit_id' => $this->box->id,
                        'input_qty' => 3,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        // 3. Barang Keluar: 8 PCS -> 22 PCS remaining
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'recipient_unit' => 'Ruang Tindakan',
                'notes' => 'Pemakaian mingguan',
                'items' => [
                    [
                        'item_id' => $salonpas->id,
                        'input_unit_id' => $this->pcs->id,
                        'input_qty' => 8,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $issue = GoodsIssue::query()->firstOrFail();

        // Reject insufficient stock atomically
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [
                    [
                        'item_id' => $salonpas->id,
                        'input_unit_id' => $this->pcs->id,
                        'input_qty' => 999,
                    ],
                ],
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame(1, GoodsIssue::query()->count());

        // Edit Barang Keluar: 8 PCS -> 5 PCS (= 25 PCS remaining)
        $this->actingAs($this->nurse)
            ->put(route('master.clinic-supplies.issues.update', $issue->id), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::UNIT_DISTRIBUTION->value,
                'recipient_unit' => 'Ruang Periksa',
                'items' => [
                    [
                        'item_id' => $salonpas->id,
                        'input_unit_id' => $this->pcs->id,
                        'input_qty' => 5,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        // Verify Tab 1 (stocks) shows accurate totals (30 in, 5 out, 25 remaining)
        // even when user's kpi_period preference points to a different month
        $this->nurse->forceFill(['preferences' => ['kpi_period' => '2025-01']])->save();

        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index', ['tab' => 'stocks']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'stocks')
                ->where('summary.total_items', 1)
                ->where('summary.total_stock_units', 25)
                ->where('summary.month_in', 30)
                ->where('summary.month_out', 5)
                ->has('supplyStocks.data', 1)
                ->where('supplyStocks.data.0.name', 'Salonpas Klinik')
                ->where('supplyStocks.data.0.month_in', 30)
                ->where('supplyStocks.data.0.month_out', 5)
                ->where('supplyStocks.data.0.total_stock', 25)
            );

        // Verify Tab 2 (history) shows exactly 2 unified rows (no duplicates after edits)
        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index', ['tab' => 'history']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'history')
                ->has('history.data', 2)
                ->where('history.data.0.direction', 'out')
                ->where('history.data.0.base_qty', 5)
                ->where('history.data.0.qty_after', 25)
                ->where('history.data.1.direction', 'in')
                ->where('history.data.1.base_qty', 30)
                ->where('history.data.1.is_pure_clinic_supply', true)
            );

        // Filter direction=in & direction=out & item_id
        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index', [
                'tab' => 'history',
                'direction' => 'in',
                'item_id' => $salonpas->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('history.data', 1)
                ->where('history.data.0.direction', 'in')
            );

        // Delete Barang Keluar -> restores 5 PCS (= 30 PCS remaining)
        $this->actingAs($this->nurse)
            ->delete(route('master.clinic-supplies.issues.destroy', $issue->id))
            ->assertSessionHas('success');

        $this->assertSame(
            30.0,
            (float) StockBalance::query()->where('item_id', $salonpas->id)->sum('qty_on_hand')
        );

        // Delete Barang Masuk -> reduces 30 PCS (= 0 PCS remaining)
        $this->actingAs($this->nurse)
            ->delete(route('master.clinic-supplies.receipts.destroy', $receipt->id))
            ->assertSessionHas('success');

        $this->assertSame(
            0.0,
            (float) StockBalance::query()->where('item_id', $salonpas->id)->sum('qty_on_hand')
        );
    }

    public function test_clinic_supply_is_separated_from_medicine_menus_and_exports(): void
    {
        $freshcare = Item::query()->create([
            'sku' => 'KLN-SEP-01',
            'name' => 'Freshcare Minyak Angin',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 2,
        ]);

        // Record clinic supply in & out
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [['item_id' => $freshcare->id, 'input_qty' => 10]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $freshcare->id, 'input_qty' => 2]],
            ])
            ->assertSessionHas('success');

        // Excluded from Stok & Barang (only medicine appears)
        $this->actingAs($this->nurse)
            ->get(route('inventory.stocks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_items', 1)
                ->has('stocks.data', 1)
                ->where('stocks.data.0.id', $this->medicine->id)
                ->where('categories', fn ($cats) => collect($cats)->doesntContain('item_type', ItemType::CLINIC_SUPPLY->value))
            );

        // Excluded from Ambil Stok
        $this->actingAs($this->nurse)
            ->get(route('transactions.goods-receipts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('receipts.data', 0)
                ->where('items', fn ($items) => collect($items)->doesntContain('id', $freshcare->id))
            );

        // Excluded from Pemakaian Klinik
        $this->actingAs($this->nurse)
            ->get(route('transactions.goods-issues.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('issues.data', 0)
                ->where('items', fn ($items) => collect($items)->doesntContain('id', $freshcare->id))
            );

        // Excluded from Kunjungan Pasien & Kotak P3K dropdowns
        $this->actingAs($this->nurse)
            ->get(route('patient-visits.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('availableItems', fn ($items) => collect($items)->doesntContain('id', $freshcare->id))
            );

        $this->actingAs($this->nurse)
            ->get(route('first-aid-kits.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('availableItems', fn ($items) => collect($items)->doesntContain('id', $freshcare->id))
            );

        // Global search routes clinic supply to /master/barang-klinik
        $this->actingAs($this->nurse)
            ->getJson('/search/global?q=freshcare')
            ->assertOk()
            ->assertJsonPath('items.0.url', route('master.clinic-supplies.index', ['tab' => 'stocks', 'search' => $freshcare->sku]));

        // Excluded from main stocks, goods_receipts, and goods_issues CSV exports
        foreach (['stocks', 'goods_receipts', 'goods_issues', 'movements'] as $mainType) {
            $csv = $this->actingAs($this->nurse)->get("/exports/{$mainType}?format=csv");
            $csv->assertOk();
            $this->assertStringNotContainsString('Freshcare Minyak Angin', $csv->streamedContent());
        }
    }

    public function test_rejects_non_clinic_supply_items_and_blocks_medicine_document_mutation(): void
    {
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'items' => [['item_id' => $this->medicine->id, 'input_qty' => 5]],
            ])
            ->assertSessionHasErrors('items.0.item_id');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $this->medicine->id, 'input_qty' => 2]],
            ])
            ->assertSessionHasErrors('items.0.item_id');

        $receiptService = app(GoodsReceiptService::class);
        $gr = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Obat',
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_qty' => 10,
                    'expiry_date' => today()->addDays(90)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($gr, $this->nurse);

        $issueService = app(GoodsIssueService::class);
        $gi = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [['item_id' => $this->medicine->id, 'input_qty' => 3]],
        ], $this->nurse);
        $issueService->post($gi, $this->nurse);

        $soap = Item::query()->create([
            'sku' => 'KLN-SOAP-01',
            'name' => 'Sabun Cuci Tangan',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 2,
        ]);

        $this->actingAs($this->nurse)
            ->put(route('master.clinic-supplies.receipts.update', $gr->id), [
                'receipt_date' => today()->toDateString(),
                'items' => [['item_id' => $soap->id, 'input_qty' => 1]],
            ])
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->delete(route('master.clinic-supplies.receipts.destroy', $gr->id))
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->put(route('master.clinic-supplies.issues.update', $gi->id), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $soap->id, 'input_qty' => 1]],
            ])
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->delete(route('master.clinic-supplies.issues.destroy', $gi->id))
            ->assertNotFound();
    }

    public function test_exports_clinic_supply_reports_in_pdf_xlsx_and_csv(): void
    {
        $soap = Item::query()->create([
            'sku' => 'KLN-EXP-01',
            'name' => 'Sabun Antiseptik Klinik',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 3,
        ]);

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [['item_id' => $soap->id, 'input_qty' => 10]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'recipient_unit' => 'Ruang Periksa',
                'items' => [['item_id' => $soap->id, 'input_qty' => 2]],
            ])
            ->assertSessionHas('success');

        foreach (['clinic_supplies_in', 'clinic_supplies_out', 'clinic_supplies_stock', 'clinic_supplies_history'] as $type) {
            $pdf = $this->actingAs($this->nurse)->get("/exports/{$type}?format=pdf");
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

            $xlsx = $this->actingAs($this->nurse)->get("/exports/{$type}?format=xlsx");
            $xlsx->assertOk();
            $xlsxFile = $xlsx->baseResponse->getFile()->getPathname();
            $this->assertStringStartsWith('PK', (string) file_get_contents($xlsxFile));
            @unlink($xlsxFile);

            $csv = $this->actingAs($this->nurse)->get("/exports/{$type}?format=csv");
            $csv->assertOk();
            $csvContent = $csv->streamedContent();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
            $this->assertStringContainsString('Sabun Antiseptik Klinik', $csvContent);
        }
    }

    public function test_auto_ensures_clinic_supply_category_when_missing(): void
    {
        $pack = Unit::query()->where('code', 'PACK')->firstOrFail();

        ItemCategory::query()->where('code', 'CAT-KLINIK')->delete();
        ItemCategory::clearOptionsCache();

        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 1)
                ->where('categories.0.code', 'CAT-KLINIK')
                ->where('categories.0.item_type', ItemType::CLINIC_SUPPLY->value)
            );

        ItemCategory::query()->where('code', 'CAT-KLINIK')->delete();
        ItemCategory::clearOptionsCache();

        $this->actingAs($this->nurse)
            ->post(route('master.items.store'), [
                'name' => 'Salonpas',
                'base_unit_id' => $this->pcs->id,
                'item_type' => ItemType::CLINIC_SUPPLY->value,
                'min_stock' => 2,
                'track_expiry' => false,
                'unit_conversions' => [
                    ['from_unit_id' => $pack->id, 'conversion_factor' => 8],
                ],
            ])
            ->assertSessionHas('success');

        $item = Item::query()->where('name', 'Salonpas')->firstOrFail();
        $this->assertSame(ItemType::CLINIC_SUPPLY, $item->item_type);
        $this->assertSame(1, $item->unitConversions()->count());
        $this->assertSame('CAT-KLINIK', $item->category?->code);
    }

    public function test_dashboard_metrics_and_charts_exclude_clinic_supply_and_report_supply_counts_separately(): void
    {
        $tisu = Item::query()->create([
            'sku' => 'KLN-DASH-01',
            'name' => 'Tisu Operasional Klinik',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 20,
        ]);

        // Receipt & issue for medicine
        $receiptService = app(GoodsReceiptService::class);
        $grMed = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Obat',
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_qty' => 40,
                    'expiry_date' => today()->addDays(120)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($grMed, $this->nurse);

        $issueService = app(GoodsIssueService::class);
        $giMed = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                ['item_id' => $this->medicine->id, 'input_qty' => 5],
            ],
        ], $this->nurse);
        $issueService->post($giMed, $this->nurse);

        // Receipt & issue for clinic supply (ends at 10 <= min_stock 20)
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [['item_id' => $tisu->id, 'input_qty' => 100]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $tisu->id, 'input_qty' => 90]],
            ])
            ->assertSessionHas('success');

        // Monthly dashboard range
        $this->actingAs($this->nurse)
            ->get('/dashboard?range=month&year='.today()->year.'&month='.today()->month)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.active_items', 1)
                ->where('metrics.total_stock_units', 35)
                ->where('metrics.low_stock_items', 0)
                ->where('metrics.clinic_supply_total_items', 1)
                ->where('metrics.clinic_supply_low_stock_items', 1)
                ->where('metrics.stock_in_in_period', 40)
                ->where('metrics.stock_out_in_period', 5)
                ->where('charts.stockHealth.safe', 1)
                ->where('charts.stockHealth.low', 0)
                ->where('charts.stockHealth.out', 0)
                ->has('lowStockItems', 0)
                ->has('charts.topMedicines', 1)
                ->where('charts.topMedicines.0.name', 'Paracetamol 500mg')
                ->where('charts.topMedicines.0.qty', 5)
            );

        // Yearly dashboard range (KpiPeriodService)
        $this->actingAs($this->nurse)
            ->get('/dashboard?range=year&year='.today()->year)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.stock_in_in_period', 40)
                ->where('metrics.stock_out_in_period', 5)
            );
    }

    public function test_global_search_routes_clinic_supply_and_medicine_documents_separately(): void
    {
        $soap = Item::query()->create([
            'sku' => 'KLN-GS-01',
            'name' => 'Sabun Cair Klinik',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 2,
        ]);

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [['item_id' => $soap->id, 'input_qty' => 10]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $soap->id, 'input_qty' => 3]],
            ])
            ->assertSessionHas('success');

        $supplyReceipt = GoodsReceipt::query()->firstOrFail();
        $supplyIssue = GoodsIssue::query()->firstOrFail();

        $receiptService = app(GoodsReceiptService::class);
        $medReceipt = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Obat',
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_qty' => 15,
                    'expiry_date' => today()->addDays(90)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($medReceipt, $this->nurse);

        $issueService = app(GoodsIssueService::class);
        $medIssue = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [['item_id' => $this->medicine->id, 'input_qty' => 4]],
        ], $this->nurse);
        $issueService->post($medIssue, $this->nurse);

        $this->actingAs($this->nurse)
            ->getJson('/search/global?q='.$supplyReceipt->receipt_number)
            ->assertOk()
            ->assertJsonPath(
                'receipts.0.url',
                route('master.clinic-supplies.index', ['tab' => 'history', 'direction' => 'in', 'search' => $supplyReceipt->receipt_number])
            );

        $this->actingAs($this->nurse)
            ->getJson('/search/global?q='.$supplyIssue->issue_number)
            ->assertOk()
            ->assertJsonPath(
                'issues.0.url',
                route('master.clinic-supplies.index', ['tab' => 'history', 'direction' => 'out', 'search' => $supplyIssue->issue_number])
            );

        $this->actingAs($this->nurse)
            ->getJson('/search/global?q='.$medReceipt->receipt_number)
            ->assertOk()
            ->assertJsonPath(
                'receipts.0.url',
                route('transactions.goods-receipts.index', ['search' => $medReceipt->receipt_number])
            );

        $this->actingAs($this->nurse)
            ->getJson('/search/global?q='.$medIssue->issue_number)
            ->assertOk()
            ->assertJsonPath(
                'issues.0.url',
                route('transactions.goods-issues.index', ['search' => $medIssue->issue_number])
            );
    }

    public function test_medicine_endpoints_reject_clinic_supply_items_and_block_clinic_supply_document_mutation(): void
    {
        $supply = Item::query()->create([
            'sku' => 'KLN-GRD-01',
            'name' => 'Kantong Sampah Medis',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 5,
        ]);

        // Reject clinic_supply in medicine receipt, issue, patient visit, and P3K
        $this->actingAs($this->nurse)
            ->post(route('transactions.goods-receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'items' => [['item_id' => $supply->id, 'input_qty' => 5]],
            ])
            ->assertSessionHasErrors('items.0.item_id');

        $this->actingAs($this->nurse)
            ->post(route('transactions.goods-issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $supply->id, 'input_qty' => 2]],
            ])
            ->assertSessionHasErrors('items.0.item_id');

        $this->actingAs($this->nurse)
            ->post(route('patient-visits.store'), [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Budi Santoso',
                'complaint' => 'Pusing',
                'items' => [['item_id' => $supply->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors('items.0.item_id');

        $this->actingAs($this->nurse)
            ->post(route('first-aid-kits.store'), [
                'name' => 'Kotak P3K Test',
                'location' => 'Gudang',
                'items' => [['item_id' => $supply->id, 'standard_qty' => 2, 'current_qty' => 1]],
            ])
            ->assertSessionHasErrors('items.0.item_id');

        // Create pure clinic_supply receipt & issue
        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [['item_id' => $supply->id, 'input_qty' => 10]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $supply->id, 'input_qty' => 2]],
            ])
            ->assertSessionHas('success');

        $supplyReceipt = GoodsReceipt::query()->firstOrFail();
        $supplyIssue = GoodsIssue::query()->firstOrFail();

        // Medicine transaction update & delete routes return 404 for pure clinic_supply documents
        $this->actingAs($this->nurse)
            ->put(route('transactions.goods-receipts.update', $supplyReceipt->id), [
                'receipt_date' => today()->toDateString(),
                'items' => [['item_id' => $this->medicine->id, 'input_qty' => 1]],
            ])
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->delete(route('transactions.goods-receipts.destroy', $supplyReceipt->id))
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->put(route('transactions.goods-issues.update', $supplyIssue->id), [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $this->medicine->id, 'input_qty' => 1]],
            ])
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->delete(route('transactions.goods-issues.destroy', $supplyIssue->id))
            ->assertNotFound();
    }

    public function test_clinic_supply_history_supports_date_range_filtering(): void
    {
        $tisu = Item::query()->create([
            'sku' => 'KLN-DATE-01',
            'name' => 'Tisu Wajah',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 2,
        ]);

        $oldDate = '2026-10-05';
        $newDate = '2026-12-20';

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => $oldDate,
                'source_name' => 'Gudang Lama',
                'items' => [['item_id' => $tisu->id, 'input_qty' => 10]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.issues.store'), [
                'issue_date' => $newDate,
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [['item_id' => $tisu->id, 'input_qty' => 4]],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index', [
                'tab' => 'history',
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('history.data', 1)
                ->where('history.data.0.date', $newDate)
                ->where('history.data.0.direction', 'out')
                ->where('filters.date_from', '2026-12-01')
                ->where('filters.date_to', '2026-12-31')
            );
    }

    public function test_expiry_alerts_page_and_export_exclude_clinic_supply_batches(): void
    {
        $supplyWithBatch = Item::query()->create([
            'sku' => 'KLN-EXP-BAT',
            'name' => 'Hand Sanitizer Klinik',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 1,
        ]);

        $receiptService = app(GoodsReceiptService::class);
        $grMed = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Obat',
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_qty' => 10,
                    'expiry_date' => today()->addDays(15)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($grMed, $this->nurse);

        $grSupply = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Umum',
            'items' => [
                [
                    'item_id' => $supplyWithBatch->id,
                    'input_qty' => 5,
                    'expiry_date' => today()->addDays(10)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($grSupply, $this->nurse);

        $this->actingAs($this->nurse)
            ->get(route('inventory.stocks.index', ['tab' => 'expiry']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('expiryAlerts', 1)
                ->where('expiryAlerts.0.item_name', 'Paracetamol 500mg')
            );

        $this->actingAs($this->nurse)
            ->get(route('inventory.expiry.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.critical', 1)
                ->has('batches.data', 1)
                ->where('batches.data.0.item_name', 'Paracetamol 500mg')
            );

        $csv = $this->actingAs($this->nurse)->get('/exports/expiry?format=csv');
        $csv->assertOk();
        $csvContent = $csv->streamedContent();
        $this->assertStringContainsString('Paracetamol 500mg', $csvContent);
        $this->assertStringNotContainsString('Hand Sanitizer Klinik', $csvContent);
    }

    public function test_clinic_supply_index_provides_low_stock_items_excluding_safe_supplies_and_medicines(): void
    {
        $lowSupply = Item::query()->create([
            'sku' => 'KLN-LOW-01',
            'name' => 'Tisu Lipat Klinik',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 10,
            'max_stock' => 30,
        ]);

        $safeSupply = Item::query()->create([
            'sku' => 'KLN-SAFE-01',
            'name' => 'Sabun Botol Klinik',
            'category_id' => $this->clinicCategory->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 5,
            'max_stock' => 20,
        ]);

        $this->actingAs($this->nurse)
            ->post(route('master.clinic-supplies.receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [
                    ['item_id' => $lowSupply->id, 'input_qty' => 4],
                    ['item_id' => $safeSupply->id, 'input_qty' => 12],
                ],
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->get(route('master.clinic-supplies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('lowStockItems', 1)
                ->where('lowStockItems.0.id', $lowSupply->id)
                ->where('lowStockItems.0.name', 'Tisu Lipat Klinik')
                ->where('lowStockItems.0.total_stock', 4)
                ->where('lowStockItems.0.min_stock', 10)
                ->where('lowStockItems.0.suggested_qty', 26)
            );
    }
}
