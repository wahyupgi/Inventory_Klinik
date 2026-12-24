<?php

namespace Tests\Feature\Master;

use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WarehouseAndLocationTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');
        $this->warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
    }

    public function test_update_warehouse_profile_and_manage_locations(): void
    {
        $this->actingAs($this->nurse)
            ->get('/master/warehouses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Master/Warehouses/Index')
                ->where('warehouse.code', 'GDG-KLINIK')
                ->has('locations', 5)
            );

        $this->actingAs($this->nurse)
            ->put("/master/warehouses/{$this->warehouse->id}", [
                'name' => 'Gudang Klinik Gedung A',
                'address' => 'Lantai 1 Area Produksi',
            ])
            ->assertSessionHas('success');

        $this->assertSame('Gudang Klinik Gedung A', $this->warehouse->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['event' => 'warehouse.updated', 'auditable_id' => $this->warehouse->id]);

        // Create location
        $this->actingAs($this->nurse)
            ->post('/master/warehouses/locations', [
                'warehouse_id' => $this->warehouse->id,
                'code' => 'rak-emergensi',
                'name' => 'Rak Emergensi',
                'zone_type' => 'medicine',
            ])
            ->assertSessionHas('success');

        $loc = StorageLocation::query()->where('code', 'RAK-EMERGENSI')->firstOrFail();

        // Duplicate code in same warehouse rejected
        $this->actingAs($this->nurse)
            ->post('/master/warehouses/locations', [
                'warehouse_id' => $this->warehouse->id,
                'code' => 'RAK-EMERGENSI',
                'name' => 'Duplikat',
                'zone_type' => 'medicine',
            ])
            ->assertSessionHasErrors('code');

        // Block delete when referenced by a batch
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'AMP')->firstOrFail();
        $item = Item::query()->create([
            'sku' => 'OBT-LOC-01',
            'name' => 'Epinephrine Ampul',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);
        ItemBatch::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'storage_location_id' => $loc->id,
            'item_id' => $item->id,
            'batch_number' => 'B-LOC-1',
            'qty_received' => 5,
            'qty_remaining' => 5,
            'received_date' => today(),
        ]);

        $this->actingAs($this->nurse)
            ->delete("/master/warehouses/locations/{$loc->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('storage_locations', ['id' => $loc->id]);
    }
}
