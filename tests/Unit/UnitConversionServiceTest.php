<?php

namespace Tests\Unit;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemUnitConversion;
use App\Models\Unit;
use App\Services\Inventory\UnitConversionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UnitConversionServiceTest extends TestCase
{
    use RefreshDatabase;

    private UnitConversionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->service = new UnitConversionService;
    }

    public function test_base_unit_conversion_returns_factor_one(): void
    {
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-T001',
            'name' => 'Paracetamol 500mg',
            'category_id' => $category->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
        ]);

        $result = $this->service->toBaseQty($item, $tab, 25);

        $this->assertSame('1.0000', $result['conversion_factor']);
        $this->assertSame('25.0000', $result['base_qty']);
    }

    public function test_multi_unit_conversion_box_to_tablet(): void
    {
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();
        $box = Unit::query()->where('code', 'BOX')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-T002',
            'name' => 'Amoxicillin 500mg',
            'category_id' => $category->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
        ]);

        ItemUnitConversion::query()->create([
            'item_id' => $item->id,
            'from_unit_id' => $box->id,
            'to_unit_id' => $tab->id,
            'conversion_factor' => 100,
            'is_active' => true,
        ]);

        $result = $this->service->toBaseQty($item, $box, 3);

        $this->assertSame('100.0000', $result['conversion_factor']);
        $this->assertSame('300.0000', $result['base_qty']);
    }

    public function test_decimal_validation_rejects_non_decimal_unit_and_allows_decimal_unit(): void
    {
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();
        $ml = Unit::query()->where('code', 'ML')->firstOrFail();

        $liquid = Item::query()->create([
            'sku' => 'OBT-T003',
            'name' => 'Antiseptik Cair',
            'category_id' => $category->id,
            'base_unit_id' => $ml->id,
            'item_type' => 'medicine',
        ]);

        $ok = $this->service->toBaseQty($liquid, $ml, 2.5);
        $this->assertSame('2.5000', $ok['base_qty']);

        $tablet = Item::query()->create([
            'sku' => 'OBT-T004',
            'name' => 'Ibuprofen',
            'category_id' => $category->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
        ]);

        $this->expectException(ValidationException::class);
        $this->service->toBaseQty($tablet, $tab, 1.5);
    }

    public function test_unknown_unit_conversion_throws_validation_exception(): void
    {
        $category = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();
        $box = Unit::query()->where('code', 'BOX')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-T005',
            'name' => 'CTM 4mg',
            'category_id' => $category->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
        ]);

        $this->expectException(ValidationException::class);
        $this->service->toBaseQty($item, $box, 2);
    }
}
