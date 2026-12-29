<?php

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Models\FirstAidKit;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Clinic\PatientVisitService;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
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

        // Active near-expiry batch (20 days)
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

        // Boundary day (exact 60th day) + quarantined status should also count as near_expiry (matching StockController)
        ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $lowItem->id,
            'batch_number' => 'B-BOUNDARY-Q',
            'expiry_date' => today()->addDays(60),
            'qty_received' => 5,
            'qty_remaining' => 5,
            'received_date' => today()->subDays(5),
            'status' => BatchStatus::QUARANTINED->value,
        ]);

        // Expired batch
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
                ->where('metrics.near_expiry_batches', 2)
                ->where('metrics.expired_batches', 1)
                ->where('range', 'month')
                ->where('kpiPeriod', today()->format('Y-m'))
                ->where('isCurrentPeriod', true)
                ->has('lastUpdatedAt')
                ->has('lowStockClinicSupplies', 0)
                ->has('charts.visitTrend.labels', today()->daysInMonth)
                ->has('charts.stockFlow.labels', today()->daysInMonth)
                ->where('charts.stockHealth.low', 1)
            );
    }

    public function test_dashboard_charts_aggregate_visits_and_exclude_disposal_from_top_medicines(): void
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

        $disposedMedicine = Item::query()->create([
            'sku' => 'OBT-DISP',
            'name' => 'Vitamin Kadaluarsa',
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
                [
                    'item_id' => $disposedMedicine->id,
                    'input_qty' => 50,
                    'expiry_date' => today()->subDays(2)->toDateString(),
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

        $expiredBatch = ItemBatch::query()
            ->where('item_id', $disposedMedicine->id)
            ->firstOrFail();

        $issueService = app(GoodsIssueService::class);
        $disposalDraft = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::EXPIRED_DISPOSAL->value,
            'notes' => 'Buang batch kadaluarsa',
            'items' => [
                [
                    'item_id' => $disposedMedicine->id,
                    'batch_id' => $expiredBatch->id,
                    'input_unit_id' => $unit->id,
                    'input_qty' => 50,
                ],
            ],
        ], $nurse);
        $issueService->post($disposalDraft, $nurse);

        $this->actingAs($nurse)
            ->get('/dashboard?range=7d')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('range', 'week')
                ->where('isCurrentPeriod', true)
                ->where('metrics.visits_today', 1)
                ->has('charts.visitTrend.labels', 7)
                ->where('charts.visitTrend.total.6', 1)
                ->where('charts.visitTrend.with_medicine.6', 1)
                ->where('charts.stockFlow.stock_in.6', 80)
                ->where('charts.stockFlow.stock_out.6', 54)
                ->has('charts.topMedicines', 1)
                ->where('charts.topMedicines.0.name', 'Paracetamol 500mg')
                ->where('charts.topMedicines.0.qty', 4)
                ->where('charts.visitsByDepartment.labels.0', 'Produksi')
                ->where('charts.visitsByDepartment.counts.0', 1)
                ->where('charts.stockHealth.safe', 1)
                ->has('recentVisits', 1)
            );
    }

    public function test_dashboard_sorts_first_aid_kits_by_urgency_and_lists_low_clinic_supplies(): void
    {
        $nurse = User::factory()->create();
        $nurse->assignRole('perawat');

        $supplyCategory = ItemCategory::ensureClinicSupplyCategory();
        $pcs = Unit::query()->where('code', 'PCS')->firstOrFail();

        Item::query()->create([
            'sku' => 'SUP-LOW',
            'name' => 'Tisu Medis',
            'category_id' => $supplyCategory->id,
            'base_unit_id' => $pcs->id,
            'item_type' => ItemType::CLINIC_SUPPLY->value,
            'min_stock' => 10,
            'is_active' => true,
        ]);

        FirstAidKit::query()->create([
            'code' => 'P3K-001',
            'name' => 'Kotak Aman',
            'location' => 'Lobi',
            'check_interval_days' => 30,
            'last_checked_at' => now(),
            'last_condition' => 'good',
            'is_active' => true,
        ]);

        FirstAidKit::query()->create([
            'code' => 'P3K-002',
            'name' => 'Kotak Overdue',
            'location' => 'Gudang',
            'check_interval_days' => 30,
            'last_checked_at' => now()->subDays(45),
            'last_condition' => 'good',
            'is_active' => true,
        ]);

        FirstAidKit::query()->create([
            'code' => 'P3K-003',
            'name' => 'Kotak Kurang',
            'location' => 'Sewing',
            'check_interval_days' => 30,
            'last_checked_at' => now(),
            'last_condition' => 'needs_refill',
            'is_active' => true,
        ]);

        FirstAidKit::query()->create([
            'code' => 'P3K-004',
            'name' => 'Kotak Rusak',
            'location' => 'Packing',
            'check_interval_days' => 30,
            'last_checked_at' => now(),
            'last_condition' => 'damaged',
            'is_active' => true,
        ]);

        $this->actingAs($nurse)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('metrics.clinic_supply_total_items', 1)
                ->where('metrics.clinic_supply_low_stock_items', 1)
                ->has('lowStockClinicSupplies', 1)
                ->where('lowStockClinicSupplies.0.name', 'Tisu Medis')
                ->where('metrics.p3k_total', 4)
                ->where('metrics.p3k_needs_attention', 3)
                ->where('firstAidKits.0.code', 'P3K-004')
                ->where('firstAidKits.1.code', 'P3K-003')
                ->where('firstAidKits.2.code', 'P3K-002')
                ->where('firstAidKits.3.code', 'P3K-001')
            );
    }

    public function test_user_without_dashboard_view_permission_receives_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertForbidden();
    }

    public function test_dashboard_omits_sensitive_module_data_when_user_lacks_module_permissions(): void
    {
        $role = Role::query()->firstOrCreate(['name' => 'dashboard_only', 'guard_name' => 'web']);
        $role->syncPermissions(['dashboard.view']);
        $viewer = User::factory()->create();
        $viewer->assignRole($role);

        $nurse = User::factory()->create();
        $nurse->assignRole('perawat');

        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();
        Item::query()->create([
            'sku' => 'OBT-HIDE',
            'name' => 'Hidden Low Medicine',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
            'min_stock' => 20,
            'is_active' => true,
        ]);

        FirstAidKit::query()->create([
            'code' => 'P3K-HIDE',
            'name' => 'Hidden Kit',
            'location' => 'Gudang',
            'check_interval_days' => 30,
            'last_condition' => 'needs_refill',
            'is_active' => true,
        ]);

        app(PatientVisitService::class)->createVisit([
            'visit_date' => today()->toDateString(),
            'employee_name' => 'Pasien Rahasia',
            'department' => 'HRD',
            'complaint' => 'Keluhan Medis Rahasia',
            'items' => [],
        ], $nurse);

        $this->actingAs($viewer)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->has('recentVisits', 0)
                ->has('lowStockItems', 0)
                ->has('lowStockClinicSupplies', 0)
                ->has('firstAidKits', 0)
                ->where('metrics.visits_today', 0)
                ->where('metrics.visits_this_month', 0)
                ->where('metrics.p3k_total', 0)
                ->where('metrics.p3k_needs_attention', 0)
                ->has('charts.visitsByDepartment.labels', 0)
            );
    }
}
