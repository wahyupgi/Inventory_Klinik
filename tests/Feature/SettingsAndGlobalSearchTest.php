<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitInspection;
use App\Models\FirstAidKitItem;
use App\Models\FirstAidKitRefill;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PatientVisit;
use App\Models\PatientVisitItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SettingsAndGlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');
    }

    public function test_update_system_settings_and_validate_threshold_order(): void
    {
        $this->actingAs($this->nurse)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Index')
                ->has('departments')
                ->has('storageOverview.tables')
                ->has('storageOverview.quota_bytes'));

        // Reject warning <= critical
        $this->actingAs($this->nurse)
            ->put('/settings', [
                'clinic_name' => 'Klinik Pabrik A',
                'clinic_timezone' => 'Asia/Jakarta',
                'expiry_critical_days' => 60,
                'expiry_warning_days' => 30,
                'expiry_notice_days' => 90,
                'dead_stock_days' => 90,
                'unit_cost_optional' => true,
                'currency' => 'IDR',
                'prefix_goods_receipt' => 'GR',
                'prefix_goods_issue' => 'GI',
                'prefix_stock_opname' => 'SO',
                'prefix_purchase_request' => 'PR',
            ])
            ->assertSessionHasErrors('expiry_warning_days');

        // Valid update
        $this->actingAs($this->nurse)
            ->put('/settings', [
                'clinic_name' => 'Klinik Pabrik Utama',
                'clinic_timezone' => 'Asia/Jakarta',
                'expiry_critical_days' => 30,
                'expiry_warning_days' => 60,
                'expiry_notice_days' => 120,
                'dead_stock_days' => 100,
                'unit_cost_optional' => false,
                'currency' => 'idr',
                'prefix_goods_receipt' => 'grn',
                'prefix_goods_issue' => 'gin',
                'prefix_stock_opname' => 'so',
                'prefix_purchase_request' => 'pr',
            ])
            ->assertSessionHas('success');

        $this->assertSame('Klinik Pabrik Utama', SystemSetting::getValue('clinic_name'));
        $this->assertSame(120, SystemSetting::getValue('expiry_notice_days'));
        $this->assertFalse(SystemSetting::getValue('unit_cost_optional'));
        $this->assertSame('GRN', SystemSetting::getValue('prefix_goods_receipt'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'settings.updated']);
    }

    public function test_global_search_returns_matching_entities_and_requires_auth(): void
    {
        $this->getJson('/search/global?q=para')->assertUnauthorized();

        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();

        Item::query()->create([
            'sku' => 'OBT-GS01',
            'name' => 'Paracetamol Klinik',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);

        Supplier::query()->create([
            'code' => 'SUP-GS01',
            'name' => 'PT Paramita Medika',
            'is_active' => true,
        ]);

        $this->actingAs($this->nurse)
            ->getJson('/search/global?q=para')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonCount(1, 'suppliers')
            ->assertJsonPath('items.0.sku', 'OBT-GS01')
            ->assertJsonPath('suppliers.0.code', 'SUP-GS01');
    }

    public function test_maintenance_endpoints_require_settings_manage_permission(): void
    {
        $unauthorized = User::factory()->create();

        $this->actingAs($unauthorized)
            ->getJson('/settings/maintenance/preview?cutoff_date='.now()->subDays(30)->toDateString())
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->post('/settings/maintenance/cleanup-system')
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->post('/settings/maintenance/purge-history', [
                'cutoff_date' => now()->subDays(30)->toDateString(),
                'include_transactions' => true,
                'include_logs' => true,
                'backup_confirmed' => true,
            ])
            ->assertForbidden();
    }

    public function test_cleanup_system_deletes_expired_sessions_cache_and_old_export_jobs(): void
    {
        DB::table('sessions')->insert([
            [
                'id' => 'expired-sess',
                'user_id' => $this->nurse->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'payload' => 'x',
                'last_activity' => now()->subHours(10)->timestamp,
            ],
            [
                'id' => 'active-sess',
                'user_id' => $this->nurse->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'payload' => 'x',
                'last_activity' => now()->timestamp,
            ],
        ]);

        DB::table('cache')->insert([
            ['key' => 'expired-key', 'value' => 'a', 'expiration' => now()->subMinutes(5)->timestamp],
            ['key' => 'active-key', 'value' => 'b', 'expiration' => now()->addMinutes(30)->timestamp],
        ]);

        DB::table('export_jobs')->insert([
            [
                'user_id' => $this->nurse->id,
                'report_type' => 'stocks',
                'format' => 'pdf',
                'status' => 'completed',
                'created_at' => now()->subDays(10),
                'updated_at' => now()->subDays(10),
            ],
            [
                'user_id' => $this->nurse->id,
                'report_type' => 'stocks',
                'format' => 'xlsx',
                'status' => 'completed',
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ],
        ]);

        $this->actingAs($this->nurse)
            ->post('/settings/maintenance/cleanup-system')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sessions', ['id' => 'expired-sess']);
        $this->assertDatabaseHas('sessions', ['id' => 'active-sess']);
        $this->assertDatabaseMissing('cache', ['key' => 'expired-key']);
        $this->assertDatabaseHas('cache', ['key' => 'active-key']);
        $this->assertSame(1, DB::table('export_jobs')->count());
        $this->assertNotNull(SystemSetting::getValue('last_maintenance_cleaned_at'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'maintenance.system_cleaned']);
    }

    public function test_purge_history_removes_old_records_safely_and_preserves_active_stock_and_master(): void
    {
        $warehouse = Warehouse::defaultActive();
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-MT01',
            'name' => 'Amoxicillin 500mg',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);

        $oldDate = now()->subDays(60)->toDateString();
        $oldDateTime = now()->subDays(60);
        $newDate = now()->subDays(5)->toDateString();
        $newDateTime = now()->subDays(5);
        $cutoffDate = now()->subDays(30)->toDateString();

        $activeBatch = ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_number' => 'B-ACTIVE',
            'qty_received' => 50,
            'qty_remaining' => 50,
            'received_date' => $oldDate,
            'status' => 'active',
        ]);

        $depletedBatch = ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_number' => 'B-DEPLETED',
            'qty_received' => 10,
            'qty_remaining' => 0,
            'received_date' => $oldDate,
            'status' => 'depleted',
        ]);
        DB::table('item_batches')->where('id', $depletedBatch->id)->update(['updated_at' => $oldDateTime]);

        $activeBalance = StockBalance::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_id' => $activeBatch->id,
            'balance_key' => "{$warehouse->id}:{$item->id}:{$activeBatch->id}",
            'qty_on_hand' => 50,
        ]);

        StockBalance::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_id' => $depletedBatch->id,
            'balance_key' => "{$warehouse->id}:{$item->id}:{$depletedBatch->id}",
            'qty_on_hand' => 0,
        ]);

        $kit = FirstAidKit::query()->create([
            'code' => 'P3K-MT01',
            'name' => 'Kotak P3K Line 1',
            'location' => 'Produksi',
        ]);
        FirstAidKitItem::query()->create([
            'first_aid_kit_id' => $kit->id,
            'item_id' => $item->id,
            'standard_qty' => 10,
            'current_qty' => 8,
        ]);

        // Old goods receipt + reversed self-FK child
        $oldReceipt = GoodsReceipt::query()->create([
            'receipt_number' => 'GR-OLD-1',
            'warehouse_id' => $warehouse->id,
            'receipt_date' => $oldDate,
            'status' => 'posted',
            'created_by' => $this->nurse->id,
        ]);
        GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $oldReceipt->id,
            'item_id' => $item->id,
            'batch_id' => $depletedBatch->id,
            'input_unit_id' => $unit->id,
            'input_qty' => 10,
            'conversion_factor' => 1,
            'base_qty' => 10,
        ]);
        $newReceiptReferencingOld = GoodsReceipt::query()->create([
            'receipt_number' => 'GR-NEW-1',
            'warehouse_id' => $warehouse->id,
            'receipt_date' => $newDate,
            'status' => 'reversed',
            'reversed_from_id' => $oldReceipt->id,
            'created_by' => $this->nurse->id,
        ]);

        // Old goods issue + P3K refill referencing it (restrictOnDelete)
        $oldIssue = GoodsIssue::query()->create([
            'issue_number' => 'GI-OLD-1',
            'warehouse_id' => $warehouse->id,
            'issue_date' => $oldDate,
            'issue_type' => 'p3k_refill',
            'first_aid_kit_id' => $kit->id,
            'status' => 'posted',
            'created_by' => $this->nurse->id,
        ]);
        GoodsIssueItem::query()->create([
            'goods_issue_id' => $oldIssue->id,
            'item_id' => $item->id,
            'batch_id' => $depletedBatch->id,
            'input_unit_id' => $unit->id,
            'input_qty' => 10,
            'conversion_factor' => 1,
            'base_qty' => 10,
        ]);
        $oldRefill = FirstAidKitRefill::query()->create([
            'first_aid_kit_id' => $kit->id,
            'goods_issue_id' => $oldIssue->id,
            'refilled_at' => $oldDate,
            'refilled_by' => $this->nurse->id,
        ]);
        $oldInspection = FirstAidKitInspection::query()->create([
            'first_aid_kit_id' => $kit->id,
            'inspected_at' => $oldDate,
            'inspected_by' => $this->nurse->id,
            'box_condition' => 'good',
        ]);

        // Old & new patient visits
        $oldVisit = PatientVisit::query()->create([
            'visit_number' => 'PV-OLD-1',
            'visit_date' => $oldDate,
            'employee_name' => 'Budi',
            'complaint' => 'Pusing',
            'handled_by' => $this->nurse->id,
        ]);
        PatientVisitItem::query()->create([
            'patient_visit_id' => $oldVisit->id,
            'item_id' => $item->id,
            'qty' => 2,
        ]);
        $newVisit = PatientVisit::query()->create([
            'visit_number' => 'PV-NEW-1',
            'visit_date' => $newDate,
            'employee_name' => 'Siti',
            'complaint' => 'Demam',
            'handled_by' => $this->nurse->id,
        ]);

        // Old & new stock movements
        StockMovement::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_id' => $depletedBatch->id,
            'movement_type' => 'receipt',
            'reference_type' => GoodsReceipt::class,
            'reference_id' => $oldReceipt->id,
            'reference_number' => 'GR-OLD-1',
            'qty_before' => 0,
            'qty_change' => 10,
            'qty_after' => 10,
            'created_by' => $this->nurse->id,
            'moved_at' => $oldDateTime,
        ]);
        StockMovement::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_id' => $activeBatch->id,
            'movement_type' => 'receipt',
            'reference_type' => GoodsReceipt::class,
            'reference_id' => $newReceiptReferencingOld->id,
            'reference_number' => 'GR-NEW-1',
            'qty_before' => 0,
            'qty_change' => 50,
            'qty_after' => 50,
            'created_by' => $this->nurse->id,
            'moved_at' => $newDateTime,
        ]);

        // Old audit log
        $oldAudit = AuditLog::query()->create([
            'user_id' => $this->nurse->id,
            'event' => 'old.event',
        ]);
        DB::table('audit_logs')->where('id', $oldAudit->id)->update(['created_at' => $oldDateTime]);

        // Validation: backup_confirmed and current_password are required
        $this->actingAs($this->nurse)
            ->post('/settings/maintenance/purge-history', [
                'cutoff_date' => $cutoffDate,
                'include_transactions' => true,
                'include_logs' => true,
                'backup_confirmed' => false,
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors(['backup_confirmed', 'current_password']);

        // Validation: missing current_password is rejected
        $this->actingAs($this->nurse)
            ->post('/settings/maintenance/purge-history', [
                'cutoff_date' => $cutoffDate,
                'include_transactions' => true,
                'include_logs' => true,
                'backup_confirmed' => true,
            ])
            ->assertSessionHasErrors('current_password');

        // Preview matches expected counts
        $this->actingAs($this->nurse)
            ->getJson("/settings/maintenance/preview?cutoff_date={$cutoffDate}&include_transactions=1&include_logs=1")
            ->assertOk()
            ->assertJsonPath('counts.patient_visits', 1)
            ->assertJsonPath('counts.goods_receipts', 1)
            ->assertJsonPath('counts.goods_issues', 1)
            ->assertJsonPath('counts.first_aid_kit_refills', 1)
            ->assertJsonPath('counts.first_aid_kit_inspections', 1)
            ->assertJsonPath('counts.stock_movements', 1)
            ->assertJsonPath('counts.depleted_batches', 1)
            ->assertJsonPath('counts.audit_logs', 1)
            ->assertJsonPath('total_rows', 8);

        // Execute purge
        $this->actingAs($this->nurse)
            ->post('/settings/maintenance/purge-history', [
                'cutoff_date' => $cutoffDate,
                'include_transactions' => true,
                'include_logs' => true,
                'backup_confirmed' => true,
                'current_password' => 'password',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Old records removed
        $this->assertDatabaseMissing('patient_visits', ['id' => $oldVisit->id]);
        $this->assertDatabaseMissing('goods_receipts', ['id' => $oldReceipt->id]);
        $this->assertDatabaseMissing('goods_issues', ['id' => $oldIssue->id]);
        $this->assertDatabaseMissing('first_aid_kit_refills', ['id' => $oldRefill->id]);
        $this->assertDatabaseMissing('first_aid_kit_inspections', ['id' => $oldInspection->id]);
        $this->assertDatabaseMissing('item_batches', ['id' => $depletedBatch->id]);
        $this->assertDatabaseMissing('audit_logs', ['id' => $oldAudit->id]);

        // Newer records & self-FK cleanup preserved
        $this->assertDatabaseHas('patient_visits', ['id' => $newVisit->id]);
        $this->assertDatabaseHas('goods_receipts', [
            'id' => $newReceiptReferencingOld->id,
            'reversed_from_id' => null,
        ]);
        $this->assertSame(1, StockMovement::query()->count());

        // Active stock, master data, and P3K kit preserved untouched
        $this->assertDatabaseHas('items', ['id' => $item->id]);
        $this->assertDatabaseHas('item_batches', ['id' => $activeBatch->id, 'qty_remaining' => 50]);
        $this->assertDatabaseHas('stock_balances', ['id' => $activeBalance->id, 'qty_on_hand' => 50]);
        $this->assertDatabaseHas('first_aid_kits', ['id' => $kit->id]);
        $this->assertDatabaseHas('first_aid_kit_items', ['first_aid_kit_id' => $kit->id, 'item_id' => $item->id, 'current_qty' => 8]);

        // Audit log & timestamp updated
        $this->assertDatabaseHas('audit_logs', ['event' => 'maintenance.history_purged']);
        $this->assertNotNull(SystemSetting::getValue('last_maintenance_cleaned_at'));
    }

    public function test_department_crud_syncs_patient_visits_and_requires_permission(): void
    {
        $unauthorized = User::factory()->create();
        $this->actingAs($unauthorized)
            ->post('/settings/departments', ['name' => 'IT'])
            ->assertForbidden();

        // Create department
        $this->actingAs($this->nurse)
            ->post('/settings/departments', ['name' => 'Packing Line 2'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $dept = Department::query()->where('name', 'Packing Line 2')->firstOrFail();

        // Reject case-insensitive duplicate
        $this->actingAs($this->nurse)
            ->post('/settings/departments', ['name' => 'packing line 2'])
            ->assertSessionHasErrors('name');

        // Record a visit using this department
        $visit = PatientVisit::query()->create([
            'visit_number' => 'PV-DEPT-1',
            'visit_date' => now()->toDateString(),
            'employee_name' => 'Andi',
            'department' => 'Packing Line 2',
            'complaint' => 'Luka kecil',
            'handled_by' => $this->nurse->id,
        ]);

        // Rename department -> syncs existing patient visits
        $this->actingAs($this->nurse)
            ->put("/settings/departments/{$dept->id}", ['name' => 'Packing Area B'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('departments', ['id' => $dept->id, 'name' => 'Packing Area B']);
        $this->assertDatabaseHas('patient_visits', ['id' => $visit->id, 'department' => 'Packing Area B']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'department.updated']);

        // Patient visits page exposes managed departmentOptions
        $this->actingAs($this->nurse)
            ->get('/kunjungan-pasien')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clinic/PatientVisits/Index')
                ->where('departmentOptions', fn ($opts) => collect($opts)->contains('Packing Area B')));

        // Delete department -> preserves existing patient visit history
        $this->actingAs($this->nurse)
            ->delete("/settings/departments/{$dept->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('departments', ['id' => $dept->id]);
        $this->assertDatabaseHas('patient_visits', ['id' => $visit->id, 'department' => 'Packing Area B']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'department.deleted']);
    }
}
