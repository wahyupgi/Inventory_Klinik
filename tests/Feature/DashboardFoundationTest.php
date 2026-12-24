<?php

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Clinic\PatientVisitService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_nurse_can_view_dashboard_with_real_database_metrics(): void
    {
        $nurse = User::factory()->create();
        $nurse->assignRole('perawat');

        $warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();

        Supplier::query()->create([
            'code' => 'SUP-001',
            'name' => 'PT Kimia Farma Trading',
            'is_active' => true,
        ]);

        $lowItem = Item::query()->create([
            'sku' => 'OBT-LOW',
            'name' => 'Antasida Tablet',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
            'min_stock' => 50,
            'is_active' => true,
        ]);

        $nearExpiryBatch = ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $lowItem->id,
            'batch_number' => 'B-NEAR',
            'expiry_date' => today()->addDays(20),
            'qty_received' => 10,
            'qty_remaining' => 10,
            'received_date' => today()->subDays(10),
            'status' => BatchStatus::ACTIVE->value,
        ]);

        ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $lowItem->id,
            'batch_number' => 'B-EXP',
            'expiry_date' => today()->subDays(5),
            'qty_received' => 5,
            'qty_remaining' => 5,
            'received_date' => today()->subDays(120),
            'status' => BatchStatus::ACTIVE->value,
        ]);

        StockBalance::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $lowItem->id,
            'batch_id' => $nearExpiryBatch->id,
            'balance_key' => StockBalance::makeKey($warehouse->id, $lowItem->id, $nearExpiryBatch->id),
            'qty_on_hand' => 15,
            'last_movement_at' => now(),
        ]);

        $this->actingAs($nurse)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('activeWarehouse.code', 'GDG-KLINIK')
                ->where('metrics.active_items', 1)
                ->where('metrics.active_suppliers', 1)
                ->where('metrics.storage_locations', 5)
                ->where('metrics.total_stock_units', 15)
                ->where('metrics.low_stock_items', 1)
                ->where('metrics.near_expiry_batches', 1)
                ->where('metrics.expired_batches', 1)
                ->where('range', '14d')
                ->has('lastUpdatedAt')
                ->has('charts.visitTrend.labels', 14)
                ->has('charts.stockFlow.labels', 14)
                ->where('charts.stockHealth.low', 1)
            );
    }

    public function test_dashboard_charts_aggregate_visits_and_medicine_usage_across_ranges(): void
    {
        $nurse = User::factory()->create();
        $nurse->assignRole('perawat');

        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();

        $medicine = Item::query()->create([
            'sku' => 'OBT-DASH',
            'name' => 'Paracetamol 500mg',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 5,
        ]);

        $receiptService = app(GoodsReceiptService::class);
        $draft = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Umum',
            'items' => [
                [
                    'item_id' => $medicine->id,
                    'input_qty' => 30,
                    'expiry_date' => today()->addDays(90)->toDateString(),
                ],
            ],
        ], null, $nurse);
        $receiptService->post($draft, $nurse);

        $visitService = app(PatientVisitService::class);
        $visitService->createVisit([
            'visit_date' => today()->toDateString(),
            'employee_name' => 'Rina Kartika',
            'department' => 'Produksi',
            'complaint' => 'Pusing dan demam',
            'items' => [
                ['item_id' => $medicine->id, 'qty' => 4, 'dosage_notes' => '3x1'],
            ],
        ], $nurse);

        $this->actingAs($nurse)
            ->get('/dashboard?range=7d')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('range', '7d')
                ->where('metrics.visits_today', 1)
                ->has('charts.visitTrend.labels', 7)
                ->where('charts.visitTrend.total.6', 1)
                ->where('charts.visitTrend.with_medicine.6', 1)
                ->where('charts.stockFlow.stock_in.6', 30)
                ->where('charts.stockFlow.stock_out.6', 4)
                ->where('charts.topMedicines.0.name', 'Paracetamol 500mg')
                ->where('charts.topMedicines.0.qty', 4)
                ->where('charts.visitsByDepartment.labels.0', 'Produksi')
                ->where('charts.visitsByDepartment.counts.0', 1)
                ->where('charts.stockHealth.safe', 1)
                ->has('recentVisits', 1)
            );
    }

    public function test_user_without_dashboard_view_permission_receives_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertForbidden();
    }
}
