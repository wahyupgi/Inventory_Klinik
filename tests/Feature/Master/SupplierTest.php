<?php

namespace Tests\Feature\Master;

use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupplierTest extends TestCase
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

    public function test_supplier_crud_search_and_delete_protection(): void
    {
        $this->actingAs($this->nurse)
            ->post('/master/suppliers', [
                'code' => 'sup-0001',
                'name' => 'PT Kimia Farma Trading',
                'contact_person' => 'Budi Santoso',
                'phone' => '081234567890',
                'email' => 'order@kft.co.id',
            ])
            ->assertSessionHas('success');

        $supplier = Supplier::query()->where('code', 'SUP-0001')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier.created', 'auditable_id' => $supplier->id]);

        // Case-insensitive search
        $this->actingAs($this->nurse)
            ->get('/master/suppliers?search=kimia')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Master/Suppliers/Index')
                ->has('suppliers.data', 1)
                ->where('suppliers.data.0.code', 'SUP-0001')
            );

        // Toggle status
        $this->actingAs($this->nurse)
            ->patch("/master/suppliers/{$supplier->id}/toggle-status")
            ->assertSessionHas('success');
        $this->assertFalse($supplier->fresh()->is_active);

        // Block delete when referenced by a batch
        $warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();
        $item = Item::query()->create([
            'sku' => 'OBT-SUP-01',
            'name' => 'Paracetamol',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);
        ItemBatch::query()->create([
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'supplier_id' => $supplier->id,
            'batch_number' => 'B-SUP-1',
            'qty_received' => 10,
            'qty_remaining' => 10,
            'received_date' => today(),
        ]);

        $this->actingAs($this->nurse)
            ->delete("/master/suppliers/{$supplier->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
    }
}
