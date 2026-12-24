<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertInertia(fn (Assert $page) => $page->component('Settings/Index'));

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
}
