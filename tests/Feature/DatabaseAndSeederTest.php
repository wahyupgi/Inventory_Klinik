<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockMovement;
use App\Models\StorageLocation;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DatabaseAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_are_idempotent_and_populate_baseline_reference_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, Warehouse::query()->where('code', 'GDG-KLINIK')->count());
        $this->assertSame(5, StorageLocation::query()->count());
        $this->assertSame(12, Unit::query()->count());
        $this->assertSame(3, ItemCategory::query()->count());
        $this->assertSame(13, SystemSetting::query()->count());

        $this->assertSame(60, SystemSetting::getValue('expiry_warning_days'));
        $this->assertSame(30, SystemSetting::getValue('p3k_check_interval_days'));
        $this->assertTrue(SystemSetting::getValue('unit_cost_optional'));

        $this->assertNotNull(Role::query()->where('name', 'perawat')->first());
        $this->assertNotNull(Role::query()->where('name', 'admin')->first());
        $this->assertNotNull(Role::query()->where('name', 'apoteker')->first());
        $this->assertSame(0, User::query()->count(), 'Seeders must not create hardcoded user accounts.');
    }

    public function test_clinic_create_user_command_creates_nurse_with_role_and_audit_log(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->artisan('clinic:create-user', [
            '--name' => 'Ns. Siti Rahma',
            '--email' => 'siti@klinik.local',
            '--password' => 'StrongPass99',
            '--role' => 'perawat',
            '--job-title' => 'Perawat Klinik Utama',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'siti@klinik.local')->firstOrFail();
        $this->assertTrue($user->hasRole('perawat'));
        $this->assertTrue($user->is_active);
        $this->assertSame('Perawat Klinik Utama', $user->job_title);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.created',
            'auditable_id' => $user->id,
        ]);
    }

    public function test_stock_movement_is_append_only(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::factory()->create();
        $warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-0001',
            'name' => 'Paracetamol 500mg',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 20,
        ]);

        $movement = StockMovement::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'movement_type' => MovementType::RECEIPT->value,
            'reference_type' => 'goods_receipt',
            'reference_id' => 1,
            'reference_number' => 'GR-202612-0001',
            'qty_before' => 0,
            'qty_change' => 100,
            'qty_after' => 100,
            'created_by' => $user->id,
            'moved_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $movement->update(['notes' => 'Tampered note']);
    }

    public function test_stock_movement_cannot_be_deleted(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::factory()->create();
        $warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-0002',
            'name' => 'Ibuprofen 400mg',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);

        $movement = StockMovement::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'movement_type' => MovementType::RECEIPT->value,
            'reference_type' => 'goods_receipt',
            'reference_id' => 2,
            'reference_number' => 'GR-202612-0002',
            'qty_before' => 0,
            'qty_change' => 50,
            'qty_after' => 50,
            'created_by' => $user->id,
            'moved_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $movement->delete();
    }

    public function test_audit_log_is_append_only(): void
    {
        $log = AuditLog::query()->create([
            'event' => 'system.test',
            'reason' => 'Initial entry',
        ]);

        $this->expectException(LogicException::class);
        $log->update(['reason' => 'Modified']);
    }
}
