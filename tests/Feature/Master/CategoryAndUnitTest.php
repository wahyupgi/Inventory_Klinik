<?php

namespace Tests\Feature\Master;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryAndUnitTest extends TestCase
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

    public function test_user_without_permission_cannot_access_categories_or_units(): void
    {
        $guestRoleUser = User::factory()->create();

        $this->actingAs($guestRoleUser)->get('/master/categories')->assertForbidden();
        $this->actingAs($guestRoleUser)->get('/master/units')->assertForbidden();
    }

    public function test_category_crud_hierarchy_and_delete_protection(): void
    {
        $root = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();

        $this->actingAs($this->nurse)
            ->get('/master/categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Master/Categories/Index'));

        // Create child category with lowercase code (should normalize uppercase)
        $this->actingAs($this->nurse)
            ->post('/master/categories', [
                'code' => 'obt-analgesik',
                'name' => 'Analgesik',
                'item_type' => 'medicine',
                'parent_id' => $root->id,
                'description' => 'Pereda nyeri',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $child = ItemCategory::query()->where('code', 'OBT-ANALGESIK')->firstOrFail();
        $this->assertSame($root->id, $child->parent_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'category.created', 'auditable_id' => $child->id]);

        // Reject mismatched parent item_type
        $this->actingAs($this->nurse)
            ->post('/master/categories', [
                'code' => 'BMH-WRONG',
                'name' => 'Salah Induk',
                'item_type' => 'bmhp',
                'parent_id' => $root->id,
            ])
            ->assertSessionHasErrors('parent_id');

        // Reject circular parent (self)
        $this->actingAs($this->nurse)
            ->put("/master/categories/{$child->id}", [
                'code' => 'OBT-ANALGESIK',
                'name' => 'Analgesik',
                'item_type' => 'medicine',
                'parent_id' => $child->id,
            ])
            ->assertSessionHasErrors('parent_id');

        // Block delete when child category has an item
        $unit = Unit::query()->where('code', 'TAB')->firstOrFail();
        $item = Item::query()->create([
            'sku' => 'OBT-CAT-01',
            'name' => 'Test Analgesik',
            'category_id' => $child->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);

        $this->actingAs($this->nurse)
            ->delete("/master/categories/{$child->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('item_categories', ['id' => $child->id]);

        // Delete succeeds once unused
        $item->delete();
        $this->actingAs($this->nurse)
            ->delete("/master/categories/{$child->id}")
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('item_categories', ['id' => $child->id]);
    }

    public function test_unit_crud_and_delete_protection(): void
    {
        $this->actingAs($this->nurse)
            ->post('/master/units', [
                'code' => 'sachet',
                'name' => 'Sachet',
                'allow_decimal' => false,
            ])
            ->assertSessionHas('success');

        $unit = Unit::query()->where('code', 'SACHET')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['event' => 'unit.created', 'auditable_id' => $unit->id]);

        $this->actingAs($this->nurse)
            ->patch("/master/units/{$unit->id}/toggle-status")
            ->assertSessionHas('success');
        $this->assertFalse($unit->fresh()->is_active);

        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $item = Item::query()->create([
            'sku' => 'OBT-UNIT-01',
            'name' => 'Oralit',
            'category_id' => $category->id,
            'base_unit_id' => $unit->id,
            'item_type' => 'medicine',
        ]);

        $this->actingAs($this->nurse)
            ->delete("/master/units/{$unit->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('units', ['id' => $unit->id]);

        $item->delete();
        $this->actingAs($this->nurse)
            ->delete("/master/units/{$unit->id}")
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('units', ['id' => $unit->id]);
    }
}
