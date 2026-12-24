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
