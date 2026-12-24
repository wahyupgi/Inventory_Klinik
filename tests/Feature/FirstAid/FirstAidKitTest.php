<?php

namespace Tests\Feature\FirstAid;

use App\Enums\IssueType;
use App\Models\FirstAidKit;
use App\Models\GoodsIssue;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FirstAidKitTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private Warehouse $warehouse;

    private Item $plaster;

    private Item $antiseptic;

    private Unit $pcs;

    private Unit $btl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');
        $this->warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();

        $bmhpCat = ItemCategory::query()->where('code', 'CAT-BMHP')->firstOrFail();
        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $this->pcs = Unit::query()->where('code', 'PCS')->firstOrFail();
        $this->btl = Unit::query()->where('code', 'BTL')->firstOrFail();

        $this->plaster = Item::query()->create([
            'sku' => 'BMH-P3K01',
            'name' => 'Plester Luka',
            'category_id' => $bmhpCat->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => 'bmhp',
            'track_batch' => false,
            'track_expiry' => false,
            'min_stock' => 10,
        ]);

        $this->antiseptic = Item::query()->create([
            'sku' => 'OBT-P3K01',
            'name' => 'Povidone Iodine 30ml',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->btl->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 2,
        ]);

        $receiptService = app(GoodsReceiptService::class);
        $draft = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Umum',
            'items' => [
                [
                    'item_id' => $this->plaster->id,
                    'input_qty' => 50,
                ],
                [
                    'item_id' => $this->antiseptic->id,
                    'input_qty' => 5,
                    'expiry_date' => today()->addDays(40)->toDateString(),
                ],
                [
                    'item_id' => $this->antiseptic->id,
                    'input_qty' => 5,
                    'expiry_date' => today()->addDays(200)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($draft, $this->nurse);
    }

    public function test_index_renders_and_creates_first_aid_kit_with_auto_code(): void
    {
        $this->actingAs($this->nurse)
            ->get('/kotak-p3k')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('FirstAid/Index'));

        $this->actingAs($this->nurse)
            ->post('/kotak-p3k', [
                'name' => 'P3K Area Produksi A',
                'location' => 'Gedung A Line 1',
                'pic_name' => 'Budi',
                'kit_type' => 'A',
                'items' => [
                    ['item_id' => $this->plaster->id, 'standard_qty' => 20, 'current_qty' => 20],
                    ['item_id' => $this->antiseptic->id, 'standard_qty' => 2, 'current_qty' => 2],
                ],
            ])
            ->assertSessionHas('success');

        $kit = FirstAidKit::query()->firstOrFail();
        $this->assertSame('P3K-001', $kit->code);
        $this->assertSame('good', $kit->last_condition);
        $this->assertCount(2, $kit->items);
    }

    public function test_inspection_updates_condition_and_refill_deducts_clinic_stock_via_fefo(): void
    {
        $this->actingAs($this->nurse)
            ->post('/kotak-p3k', [
                'name' => 'P3K Gudang Logistik',
                'location' => 'Area Gudang',
                'items' => [
                    ['item_id' => $this->plaster->id, 'standard_qty' => 20, 'current_qty' => 20],
                    ['item_id' => $this->antiseptic->id, 'standard_qty' => 4, 'current_qty' => 4],
                ],
            ])
            ->assertSessionHas('success');

        $kit = FirstAidKit::query()->firstOrFail();

        // Routine inspection finds shortages
        $this->actingAs($this->nurse)
            ->post("/kotak-p3k/{$kit->id}/inspect", [
                'inspected_at' => today()->toDateString(),
                'seal_intact' => true,
                'notes' => 'Dipakai minggu lalu',
                'items' => [
                    ['item_id' => $this->plaster->id, 'actual_qty' => 12, 'expired_or_damaged_qty' => 0],
                    ['item_id' => $this->antiseptic->id, 'actual_qty' => 1, 'expired_or_damaged_qty' => 1],
                ],
            ])
            ->assertSessionHas('success');

        $kit->refresh();
        $this->assertSame('needs_refill', $kit->last_condition);
        $this->assertNotNull($kit->last_checked_at);

        // Refill shortages (8 plaster, 3 antiseptic)
        $this->actingAs($this->nurse)
            ->post("/kotak-p3k/{$kit->id}/refill", [
                'refilled_at' => today()->toDateString(),
                'notes' => 'Isi ulang rutin',
                'items' => [
                    ['item_id' => $this->plaster->id, 'qty' => 8],
                    ['item_id' => $this->antiseptic->id, 'qty' => 3],
                ],
            ])
            ->assertSessionHas('success');

        $kit->refresh()->load('items');
        $this->assertSame('good', $kit->last_condition);

        $plasterLine = $kit->items->firstWhere('item_id', $this->plaster->id);
        $antisepticLine = $kit->items->firstWhere('item_id', $this->antiseptic->id);
        $this->assertSame(20.0, (float) $plasterLine->current_qty);
        $this->assertSame(4.0, (float) $antisepticLine->current_qty);

        // GoodsIssue created with p3k_refill
        $issue = GoodsIssue::query()->where('first_aid_kit_id', $kit->id)->firstOrFail();
        $this->assertSame(IssueType::P3K_REFILL, $issue->issue_type);

        // Clinic stock deducted accurately (plaster: 50 - 8 = 42; antiseptic earliest batch: 5 - 3 = 2)
        $plasterBalance = StockBalance::query()
            ->where('balance_key', StockBalance::makeKey($this->warehouse->id, $this->plaster->id, null))
            ->firstOrFail();
        $this->assertSame(42.0, (float) $plasterBalance->qty_on_hand);

        $earliestBatch = ItemBatch::query()
            ->where('item_id', $this->antiseptic->id)
            ->orderBy('expiry_date')
            ->firstOrFail();
        $this->assertSame(2.0, (float) $earliestBatch->qty_remaining);

        // Deleting the p3k_refill issue restores clinic stock and adjusts kit qty
        $this->actingAs($this->nurse)
            ->delete("/transactions/goods-issues/{$issue->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('goods_issues', ['id' => $issue->id]);
        $this->assertSame(50.0, (float) $plasterBalance->fresh()->qty_on_hand);
        $this->assertSame(5.0, (float) $earliestBatch->fresh()->qty_remaining);

        $kit->refresh()->load('items');
        $this->assertSame('needs_refill', $kit->last_condition);
        $this->assertSame(12.0, (float) $kit->items->firstWhere('item_id', $this->plaster->id)->current_qty);
        $this->assertSame(1.0, (float) $kit->items->firstWhere('item_id', $this->antiseptic->id)->current_qty);
    }

    public function test_refill_rolls_back_atomically_when_clinic_stock_insufficient(): void
    {
        $this->actingAs($this->nurse)
            ->post('/kotak-p3k', [
                'name' => 'P3K Kantor',
                'location' => 'Lantai 2',
                'items' => [
                    ['item_id' => $this->plaster->id, 'standard_qty' => 10, 'current_qty' => 0],
                ],
            ]);

        $kit = FirstAidKit::query()->firstOrFail();

        $this->actingAs($this->nurse)
            ->post("/kotak-p3k/{$kit->id}/refill", [
                'refilled_at' => today()->toDateString(),
                'items' => [
                    ['item_id' => $this->plaster->id, 'qty' => 999],
                ],
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, GoodsIssue::query()->where('first_aid_kit_id', $kit->id)->count());
        $this->assertSame(0.0, (float) $kit->fresh()->items->first()->current_qty);
    }

    public function test_simplified_item_creation_settings_and_global_search(): void
    {
        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();

        // Create item without SKU or item_type
        $this->actingAs($this->nurse)
            ->post('/master/items', [
                'name' => 'Ibuprofen 400mg',
                'category_id' => $obatCat->id,
                'base_unit_id' => $this->pcs->id,
                'min_stock' => 15,
                'track_expiry' => true,
            ])
            ->assertSessionHas('success');

        $created = Item::query()->where('name', 'Ibuprofen 400mg')->firstOrFail();
        $this->assertStringStartsWith('OBT-', $created->sku);
        $this->assertTrue($created->track_batch);
        $this->assertTrue($created->track_expiry);

        // Simplified settings update
        $this->actingAs($this->nurse)
            ->put('/settings', [
                'clinic_name' => 'Klinik Pabrik Sederhana',
                'expiry_critical_days' => 21,
                'expiry_warning_days' => 45,
                'p3k_check_interval_days' => 14,
            ])
            ->assertSessionHas('success');

        $this->assertSame(14, SystemSetting::getValue('p3k_check_interval_days'));

        // Global search finds Kotak P3K
        $this->actingAs($this->nurse)
            ->post('/kotak-p3k', [
                'name' => 'P3K Pos Security',
                'location' => 'Gerbang Utama',
            ]);

        $this->actingAs($this->nurse)
            ->getJson('/search/global?q=security')
            ->assertOk()
            ->assertJsonCount(1, 'first_aid_kits')
            ->assertJsonPath('first_aid_kits.0.name', 'P3K Pos Security');
    }
}
