<?php

namespace Tests\Feature\Master;

use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ItemTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private ItemCategory $obatCategory;

    private Unit $tab;

    private Unit $strip;

    private Unit $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');
        $this->obatCategory = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $this->tab = Unit::query()->where('code', 'TAB')->firstOrFail();
        $this->strip = Unit::query()->where('code', 'STRIP')->firstOrFail();
        $this->box = Unit::query()->where('code', 'BOX')->firstOrFail();
    }

    public function test_create_item_with_conversions_and_search(): void
    {
        $this->actingAs($this->nurse)
            ->post('/master/items', [
                'sku' => 'obt-0001',
                'barcode' => '8991234567890',
                'name' => 'Paracetamol 500mg',
                'generic_name' => 'Acetaminophen',
                'item_type' => 'medicine',
                'category_id' => $this->obatCategory->id,
                'base_unit_id' => $this->tab->id,
                'track_batch' => true,
                'track_expiry' => true,
                'min_stock' => 20,
                'max_stock' => 200,
                'unit_conversions' => [
                    ['from_unit_id' => $this->strip->id, 'conversion_factor' => 10],
                    ['from_unit_id' => $this->box->id, 'conversion_factor' => 100],
                ],
            ])
            ->assertSessionHas('success');

        $item = Item::query()->where('sku', 'OBT-0001')->firstOrFail();
        $this->assertSame(2, $item->unitConversions()->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'item.created', 'auditable_id' => $item->id]);

        // Case-insensitive search by generic name
        $this->actingAs($this->nurse)
            ->get('/master/items?search=acetamino')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Master/Items/Index')
                ->has('items.data', 1)
                ->where('items.data.0.sku', 'OBT-0001')
            );
    }

    public function test_item_validation_rejects_invalid_max_stock_and_duplicate_conversions(): void
    {
        $this->actingAs($this->nurse)
            ->post('/master/items', [
                'sku' => 'OBT-BAD1',
                'name' => 'Invalid Item',
                'item_type' => 'medicine',
                'category_id' => $this->obatCategory->id,
                'base_unit_id' => $this->tab->id,
                'min_stock' => 50,
                'max_stock' => 10,
                'unit_conversions' => [
                    ['from_unit_id' => $this->box->id, 'conversion_factor' => 100],
                    ['from_unit_id' => $this->box->id, 'conversion_factor' => 50],
                ],
            ])
            ->assertSessionHasErrors(['max_stock', 'unit_conversions.0.from_unit_id']);
    }

    public function test_item_with_batch_blocks_base_unit_change_and_hard_delete(): void
    {
        $item = Item::query()->create([
            'sku' => 'OBT-LOCKED',
            'name' => 'Ibuprofen 400mg',
            'item_type' => 'medicine',
            'category_id' => $this->obatCategory->id,
            'base_unit_id' => $this->tab->id,
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 10,
        ]);

        $warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'batch_number' => 'B-LOCK-1',
            'qty_received' => 100,
            'qty_remaining' => 100,
            'received_date' => today(),
        ]);

        // Cannot change base_unit_id
        $this->actingAs($this->nurse)
            ->put("/master/items/{$item->id}", [
                'sku' => 'OBT-LOCKED',
                'name' => 'Ibuprofen 400mg',
                'item_type' => 'medicine',
                'category_id' => $this->obatCategory->id,
                'base_unit_id' => $this->box->id,
                'track_batch' => true,
                'track_expiry' => true,
                'min_stock' => 10,
            ])
            ->assertSessionHasErrors('base_unit_id');

        // Cannot turn off track_batch
        $this->actingAs($this->nurse)
            ->put("/master/items/{$item->id}", [
                'sku' => 'OBT-LOCKED',
                'name' => 'Ibuprofen 400mg',
                'item_type' => 'medicine',
                'category_id' => $this->obatCategory->id,
                'base_unit_id' => $this->tab->id,
                'track_batch' => false,
                'track_expiry' => true,
                'min_stock' => 10,
            ])
            ->assertSessionHasErrors('track_batch');

        // Cannot delete
        $this->actingAs($this->nurse)
            ->delete("/master/items/{$item->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('items', ['id' => $item->id]);

        // Can deactivate instead
        $this->actingAs($this->nurse)
            ->patch("/master/items/{$item->id}/toggle-status")
            ->assertSessionHas('success');
        $this->assertFalse($item->fresh()->is_active);
    }

    public function test_force_delete_item_requires_dedicated_force_delete_permission(): void
    {
        $item = Item::query()->create([
            'sku' => 'OBT-FORCE',
            'name' => 'Cetirizine 10mg',
            'item_type' => 'medicine',
            'category_id' => $this->obatCategory->id,
            'base_unit_id' => $this->tab->id,
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 5,
        ]);

        $role = Role::query()->firstOrCreate(['name' => 'deactivate_only', 'guard_name' => 'web']);
        $role->syncPermissions(['items.view', 'items.deactivate']);
        $limitedUser = User::factory()->create();
        $limitedUser->assignRole($role);

        $this->actingAs($limitedUser)
            ->delete("/master/items/{$item->id}/force")
            ->assertForbidden();
        $this->assertDatabaseHas('items', ['id' => $item->id]);

        $this->actingAs($this->nurse)
            ->delete("/master/items/{$item->id}/force")
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('items', ['id' => $item->id]);
    }
}
