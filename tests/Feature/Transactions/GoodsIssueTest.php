<?php

namespace Tests\Feature\Transactions;

use App\Enums\BatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Models\GoodsIssue;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoodsIssueTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private Item $medicine;

    private Unit $tab;

    private GoodsReceiptService $receiptService;

    private GoodsIssueService $issueService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');
        $this->warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        $this->supplier = Supplier::query()->create([
            'code' => 'SUP-GI01',
            'name' => 'PT Anugerah Pharmindo',
            'is_active' => true,
        ]);

        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $this->tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $this->medicine = Item::query()->create([
            'sku' => 'OBT-GI01',
            'name' => 'Amoxicillin 500mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
        ]);

        $this->receiptService = app(GoodsReceiptService::class);
        $this->issueService = app(GoodsIssueService::class);
    }

    public function test_goods_issue_index_renders(): void
    {
        $this->actingAs($this->nurse)
            ->get('/transactions/goods-issues')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Transactions/GoodsIssues/Index'));
    }

    public function test_auto_fefo_allocates_earliest_expiry_and_splits_across_batches(): void
    {
        // Receive LATER expiry first, then EARLIER expiry second
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 50,
                    'batch_number' => 'BATCH-LATE',
                    'expiry_date' => today()->addDays(180)->toDateString(),
                ],
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 30,
                    'batch_number' => 'BATCH-EARLY',
                    'expiry_date' => today()->addDays(45)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        // Request 45 tablets with Auto-FEFO (should drain 30 from BATCH-EARLY, 15 from BATCH-LATE)
        $this->actingAs($this->nurse)
            ->post('/transactions/goods-issues', [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'recipient_unit' => 'Poli Umum',
                'post_now' => true,
                'idempotency_key' => 'idem-fefo-1',
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'input_unit_id' => $this->tab->id,
                        'input_qty' => 45,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $early = ItemBatch::query()->where('batch_number', 'BATCH-EARLY')->firstOrFail();
        $late = ItemBatch::query()->where('batch_number', 'BATCH-LATE')->firstOrFail();

        $this->assertSame('0.0000', number_format((float) $early->qty_remaining, 4, '.', ''));
        $this->assertSame(BatchStatus::DEPLETED, $early->status);
        $this->assertSame('35.0000', number_format((float) $late->qty_remaining, 4, '.', ''));
        $this->assertSame(BatchStatus::ACTIVE, $late->status);

        $issue = GoodsIssue::query()->with('items')->firstOrFail();
        $this->assertSame(DocumentStatus::POSTED, $issue->status);
        $this->assertCount(2, $issue->items);

        // Idempotency: re-posting with same key does NOT double-deduct
        $this->issueService->post($issue, $this->nurse, 'idem-fefo-1');
        $this->assertSame('35.0000', number_format((float) $late->fresh()->qty_remaining, 4, '.', ''));
    }

    public function test_blocks_negative_stock_across_single_or_combined_lines(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 20,
                    'batch_number' => 'BATCH-LOW',
                    'expiry_date' => today()->addDays(90)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        // Two lines of 15 + 10 = 25 > 20 available
        $issue = $this->issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::UNIT_DISTRIBUTION->value,
            'items' => [
                ['item_id' => $this->medicine->id, 'input_unit_id' => $this->tab->id, 'input_qty' => 15],
                ['item_id' => $this->medicine->id, 'input_unit_id' => $this->tab->id, 'input_qty' => 10],
            ],
        ], $this->nurse);

        try {
            $this->issueService->post($issue, $this->nurse);
            $this->fail('Expected ValidationException when combined lines exceed available stock.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // Entire transaction rolled back: batch still has full 20
        $batch = ItemBatch::query()->where('batch_number', 'BATCH-LOW')->firstOrFail();
        $this->assertSame('20.0000', number_format((float) $batch->qty_remaining, 4, '.', ''));
        $this->assertSame(DocumentStatus::DRAFT, $issue->fresh()->status);
    }

    public function test_blocks_expired_batch_for_normal_use_and_allows_expired_disposal(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->subMonths(6)->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 15,
                    'batch_number' => 'BATCH-EXPIRED',
                    'expiry_date' => today()->subDays(10)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        $expiredBatch = ItemBatch::query()->where('batch_number', 'BATCH-EXPIRED')->firstOrFail();
        $this->assertSame(BatchStatus::EXPIRED, $expiredBatch->status);

        // Normal issue with explicit expired batch must FAIL
        $normalIssue = $this->issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'batch_id' => $expiredBatch->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 5,
                ],
            ],
        ], $this->nurse);

        try {
            $this->issueService->post($normalIssue, $this->nurse);
            $this->fail('Expected ValidationException when issuing expired batch for normal clinic use.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // Expired disposal succeeds
        $disposal = $this->issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::EXPIRED_DISPOSAL->value,
            'notes' => 'Pemusnahan rutin sesuai SOP',
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'batch_id' => $expiredBatch->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 15,
                ],
            ],
        ], $this->nurse);
        $this->issueService->post($disposal, $this->nurse);

        $this->assertSame('0.0000', number_format((float) $expiredBatch->fresh()->qty_remaining, 4, '.', ''));
        $this->assertSame(DocumentStatus::POSTED, $disposal->fresh()->status);

        // Reverse disposal restores expired batch to EXPIRED status (not ACTIVE!)
        $this->issueService->reverse($disposal->fresh(), 'Koreksi berita acara', $this->nurse);
        $restored = $expiredBatch->fresh();
        $this->assertSame('15.0000', number_format((float) $restored->qty_remaining, 4, '.', ''));
        $this->assertSame(BatchStatus::EXPIRED, $restored->status);

        $balance = StockBalance::query()
            ->where('balance_key', StockBalance::makeKey($this->warehouse->id, $this->medicine->id, $expiredBatch->id))
            ->firstOrFail();
        $this->assertSame('15.0000', number_format((float) $balance->qty_on_hand, 4, '.', ''));
    }

    public function test_edit_and_delete_posted_goods_issue_adjusts_and_restores_stock(): void
    {
        $gr = $this->receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 30,
                    'batch_number' => 'BATCH-EDIT-GI',
                    'expiry_date' => today()->addDays(120)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $this->receiptService->post($gr, $this->nurse);

        $this->actingAs($this->nurse)
            ->post('/transactions/goods-issues', [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'recipient_unit' => 'Shift Pagi',
                'post_now' => true,
                'items' => [
                    ['item_id' => $this->medicine->id, 'input_qty' => 10],
                ],
            ])
            ->assertSessionHas('success');

        $issue = GoodsIssue::query()->latest('id')->firstOrFail();
        $batch = ItemBatch::query()->where('batch_number', 'BATCH-EDIT-GI')->firstOrFail();
        $this->assertSame('20.0000', number_format((float) $batch->qty_remaining, 4, '.', ''));

        // Edit posted issue from 10 -> 18
        $this->actingAs($this->nurse)
            ->put("/transactions/goods-issues/{$issue->id}", [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'recipient_unit' => 'Shift Siang',
                'items' => [
                    ['item_id' => $this->medicine->id, 'input_qty' => 18],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame('12.0000', number_format((float) $batch->fresh()->qty_remaining, 4, '.', ''));

        // Delete posted issue restores stock back to 30
        $this->actingAs($this->nurse)
            ->delete("/transactions/goods-issues/{$issue->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('goods_issues', ['id' => $issue->id]);
        $this->assertSame('30.0000', number_format((float) $batch->fresh()->qty_remaining, 4, '.', ''));
    }
}
