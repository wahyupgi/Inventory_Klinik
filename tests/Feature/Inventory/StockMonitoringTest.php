<?php

namespace Tests\Feature\Inventory;

use App\Enums\BatchStatus;
use App\Enums\IssueType;
use App\Enums\MovementType;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private Supplier $supplier;

    private Item $itemNormal;

    private Item $itemLow;

    private Item $itemZero;

    private Unit $tab;

    private GoodsReceiptService $receiptService;

    private GoodsIssueService $issueService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');

        $this->supplier = Supplier::query()->create([
            'code' => 'SUP-MON01',
            'name' => 'PT Kimia Farma Distribusi',
            'is_active' => true,
        ]);

        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $this->tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $this->itemNormal = Item::query()->create([
            'sku' => 'OBT-MON-01',
            'name' => 'Paracetamol 500mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 20,
            'max_stock' => 200,
        ]);

        $this->itemLow = Item::query()->create([
            'sku' => 'OBT-MON-02',
            'name' => 'Ibuprofen 400mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 50,
            'max_stock' => 300,
        ]);

        $this->itemZero = Item::query()->create([
            'sku' => 'OBT-MON-03',
            'name' => 'Cetirizine 10mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 10,
            'max_stock' => 100,
        ]);

        $this->receiptService = app(GoodsReceiptService::class);
        $this->issueService = app(GoodsIssueService::class);
    }

    public function test_stocks_index_reports_accurate_summary_and_filters(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 100,
                    'unit_cost' => 500,
                    'batch_number' => 'B-NORM-1',
                    'expiry_date' => today()->addDays(120)->toDateString(),
                ],
                [
                    'item_id' => $this->itemLow->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 30,
                    'unit_cost' => 1000,
                    'batch_number' => 'B-LOW-1',
                    'expiry_date' => today()->addDays(20)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        $this->actingAs($this->nurse)
            ->get('/inventory/stocks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Stocks/Index')
                ->where('summary.total_items', 3)
                ->where('summary.total_stock_units', 130)
                ->where('summary.low_stock_items', 1)
                ->where('summary.out_of_stock_items', 1)
                ->where('summary.total_stock_value', 80000)
                ->has('stocks.data', 3)
            );

        $this->actingAs($this->nurse)
            ->get('/inventory/stocks?stock_status=low')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('stocks.data', 1)
                ->where('stocks.data.0.sku', 'OBT-MON-02')
                ->where('stocks.data.0.stock_status', 'low')
            );

        $this->actingAs($this->nurse)
            ->get('/inventory/stocks?stock_status=out_of_stock')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('stocks.data', 1)
                ->where('stocks.data.0.sku', 'OBT-MON-03')
                ->where('stocks.data.0.stock_status', 'out_of_stock')
            );
    }

    public function test_batch_quarantine_blocks_fefo_and_release_restores_proper_status(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 25,
                    'batch_number' => 'B-ACTIVE-Q',
                    'expiry_date' => today()->addDays(90)->toDateString(),
                ],
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'batch_number' => 'B-EXP-Q',
                    'expiry_date' => today()->subDays(5)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        $activeBatch = ItemBatch::query()->where('batch_number', 'B-ACTIVE-Q')->firstOrFail();
        $expiredBatch = ItemBatch::query()->where('batch_number', 'B-EXP-Q')->firstOrFail();

        $this->actingAs($this->nurse)
            ->get('/inventory/batches')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Batches/Index')
                ->where('summary.active_batches', 1)
                ->where('summary.expired_batches', 1)
            );

        // Quarantine active batch
        $this->actingAs($this->nurse)
            ->post("/inventory/batches/{$activeBatch->id}/quarantine", [
                'reason' => 'Kemasan box penyok saat inspeksi rutin',
            ])
            ->assertSessionHas('success');

        $this->assertSame(BatchStatus::QUARANTINED, $activeBatch->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'batch.quarantined',
            'auditable_id' => $activeBatch->id,
            'reason' => 'Kemasan box penyok saat inspeksi rutin',
        ]);

        // Normal issue must fail because only active batch is quarantined
        $issue = $this->issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                ['item_id' => $this->itemNormal->id, 'input_unit_id' => $this->tab->id, 'input_qty' => 5],
            ],
        ], $this->nurse);

        try {
            $this->issueService->post($issue, $this->nurse);
            $this->fail('Expected ValidationException when only batch is quarantined.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // Release active batch -> restores ACTIVE
        $this->actingAs($this->nurse)
            ->post("/inventory/batches/{$activeBatch->id}/release", [
                'reason' => 'Pemeriksaan ulang menunjukkan isi tablet aman',
            ])
            ->assertSessionHas('success');

        $this->assertSame(BatchStatus::ACTIVE, $activeBatch->fresh()->status);

        // Quarantine then release expired batch -> MUST restore EXPIRED (not ACTIVE!)
        $this->actingAs($this->nurse)
            ->post("/inventory/batches/{$expiredBatch->id}/quarantine", [
                'reason' => 'Dipisahkan menunggu berita acara pemusnahan',
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->nurse)
            ->post("/inventory/batches/{$expiredBatch->id}/release", [
                'reason' => 'Uji pelepasan batch kedaluwarsa',
            ])
            ->assertSessionHas('warning');

        $this->assertSame(BatchStatus::EXPIRED, $expiredBatch->fresh()->status);
        $this->assertSame(2, AuditLog::query()->where('event', 'batch.released')->count());
    }

    public function test_expiry_index_classifies_buckets_and_filters(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'unit_cost' => 100,
                    'batch_number' => 'EXP-PAST',
                    'expiry_date' => today()->subDays(3)->toDateString(),
                ],
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'unit_cost' => 200,
                    'batch_number' => 'EXP-CRIT',
                    'expiry_date' => today()->addDays(15)->toDateString(),
                ],
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'unit_cost' => 300,
                    'batch_number' => 'EXP-WARN',
                    'expiry_date' => today()->addDays(45)->toDateString(),
                ],
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'unit_cost' => 400,
                    'batch_number' => 'EXP-NOTICE',
                    'expiry_date' => today()->addDays(75)->toDateString(),
                ],
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'unit_cost' => 500,
                    'batch_number' => 'EXP-SAFE',
                    'expiry_date' => today()->addDays(180)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        // Default all_alerts excludes EXP-SAFE (180 days)
        $this->actingAs($this->nurse)
            ->get('/inventory/expiry')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Expiry/Index')
                ->where('summary.expired', 1)
                ->where('summary.critical', 1)
                ->where('summary.warning', 1)
                ->where('summary.notice', 1)
                ->where('summary.total_value_at_risk', 10000)
                ->has('batches.data', 4)
            );

        $this->actingAs($this->nurse)
            ->get('/inventory/expiry?bucket=critical')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('batches.data', 1)
                ->where('batches.data.0.batch_number', 'EXP-CRIT')
                ->where('batches.data.0.alert_level', 'critical')
            );
    }

    public function test_movements_index_tracks_ledger_and_filters(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 40,
                    'batch_number' => 'MOV-B1',
                    'expiry_date' => today()->addDays(100)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        $gi = $this->issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 15,
                ],
            ],
        ], $this->nurse);
        $this->issueService->post($gi, $this->nurse);

        $batch = ItemBatch::query()->where('batch_number', 'MOV-B1')->firstOrFail();

        $this->actingAs($this->nurse)
            ->get('/inventory/movements')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Movements/Index')
                ->where('summary.total_movements', 2)
                ->where('summary.total_in', 40)
                ->where('summary.total_out', 15)
                ->where('summary.net_change', 25)
                ->has('movements.data', 2)
            );

        $this->actingAs($this->nurse)
            ->get('/inventory/movements?movement_type='.MovementType::ISSUE->value.'&batch_id='.$batch->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('movements.data', 1)
                ->where('movements.data.0.movement_type', 'issue')
                ->where('selectedBatch.batch_number', 'MOV-B1')
            );
    }

    public function test_permissions_are_enforced_for_monitoring_routes(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->itemNormal->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                    'batch_number' => 'PERM-B1',
                    'expiry_date' => today()->addDays(60)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);
        $batch = ItemBatch::query()->where('batch_number', 'PERM-B1')->firstOrFail();

        // Dokter has batches.view but NOT batches.quarantine
        $doctor = User::factory()->create();
        $doctor->assignRole('dokter');

        $this->actingAs($doctor)->get('/inventory/batches')->assertOk();
        $this->actingAs($doctor)->post("/inventory/batches/{$batch->id}/quarantine", ['reason' => 'Test'])->assertForbidden();
        $this->actingAs($doctor)->post("/inventory/batches/{$batch->id}/release", ['reason' => 'Test'])->assertForbidden();

        // User without any roles/permissions is blocked on all 4 monitoring pages
        $guestRole = User::factory()->create();
        $this->actingAs($guestRole)->get('/inventory/stocks')->assertForbidden();
        $this->actingAs($guestRole)->get('/inventory/batches')->assertForbidden();
        $this->actingAs($guestRole)->get('/inventory/expiry')->assertForbidden();
        $this->actingAs($guestRole)->get('/inventory/movements')->assertForbidden();
    }
}
