<?php

namespace Tests\Feature\Transactions;

use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Enums\MovementType;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\ItemUnitConversion;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoodsReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private Item $medicine;

    private Item $equipment;

    private Unit $tab;

    private Unit $box;

    private Unit $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create();
        $this->nurse->assignRole('perawat');
        $this->warehouse = Warehouse::query()->where('code', 'GDG-KLINIK')->firstOrFail();
        $this->supplier = Supplier::query()->create([
            'code' => 'SUP-GR01',
            'name' => 'PT Kimia Farma',
            'is_active' => true,
        ]);

        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $alkesCat = ItemCategory::query()->where('code', 'CAT-ALKES')->firstOrFail();
        $this->tab = Unit::query()->where('code', 'TAB')->firstOrFail();
        $this->box = Unit::query()->where('code', 'BOX')->firstOrFail();
        $this->pcs = Unit::query()->where('code', 'PCS')->firstOrFail();

        $this->medicine = Item::query()->create([
            'sku' => 'OBT-GR01',
            'name' => 'Paracetamol 500mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
        ]);

        ItemUnitConversion::query()->create([
            'item_id' => $this->medicine->id,
            'from_unit_id' => $this->box->id,
            'to_unit_id' => $this->tab->id,
            'conversion_factor' => 100,
            'is_active' => true,
        ]);

        $this->equipment = Item::query()->create([
            'sku' => 'ALK-GR01',
            'name' => 'Termometer Digital',
            'category_id' => $alkesCat->id,
            'base_unit_id' => $this->pcs->id,
            'item_type' => 'equipment',
            'track_batch' => false,
            'track_expiry' => false,
        ]);
    }

    public function test_goods_receipt_index_renders(): void
    {
        $this->actingAs($this->nurse)
            ->get('/transactions/goods-receipts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Transactions/GoodsReceipts/Index'));
    }

    public function test_create_draft_post_and_lock_goods_receipt_with_conversion(): void
    {
        Storage::fake('local');

        $attachment = UploadedFile::fake()->create('surat_jalan.pdf', 120, 'application/pdf');

        $this->actingAs($this->nurse)
            ->post('/transactions/goods-receipts', [
                'supplier_id' => $this->supplier->id,
                'receipt_date' => today()->toDateString(),
                'supplier_invoice_no' => 'INV-2026-001',
                'attachment' => $attachment,
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'input_unit_id' => $this->box->id,
                        'input_qty' => 2,
                        'batch_number' => 'BATCH-A1',
                        'expiry_date' => today()->addMonths(12)->toDateString(),
                        'unit_cost' => 500,
                    ],
                    [
                        'item_id' => $this->equipment->id,
                        'input_unit_id' => $this->pcs->id,
                        'input_qty' => 3,
                        'unit_cost' => 45000,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $receipt = GoodsReceipt::query()->firstOrFail();
        $this->assertSame(DocumentStatus::DRAFT, $receipt->status);
        $this->assertNotNull($receipt->attachment_path);

        // Authorized attachment download works
        $this->actingAs($this->nurse)
            ->get("/transactions/goods-receipts/{$receipt->id}/attachment")
            ->assertOk();

        // Post draft
        $this->actingAs($this->nurse)
            ->post("/transactions/goods-receipts/{$receipt->id}/post", [
                'idempotency_key' => 'idem-gr-001',
            ])
            ->assertSessionHas('success');

        $receipt->refresh();
        $this->assertSame(DocumentStatus::POSTED, $receipt->status);

        // Batch & balances updated accurately (2 BOX * 100 = 200 TAB)
        $batch = ItemBatch::query()->where('batch_number', 'BATCH-A1')->firstOrFail();
        $this->assertSame('200.0000', number_format((float) $batch->qty_remaining, 4, '.', ''));

        $medBalance = StockBalance::query()
            ->where('balance_key', StockBalance::makeKey($this->warehouse->id, $this->medicine->id, $batch->id))
            ->firstOrFail();
        $this->assertSame('200.0000', number_format((float) $medBalance->qty_on_hand, 4, '.', ''));

        $eqBalance = StockBalance::query()
            ->where('balance_key', StockBalance::makeKey($this->warehouse->id, $this->equipment->id, null))
            ->firstOrFail();
        $this->assertSame('3.0000', number_format((float) $eqBalance->qty_on_hand, 4, '.', ''));

        $this->assertSame(2, StockMovement::query()->where('movement_type', MovementType::RECEIPT->value)->count());

        // Idempotent retry with same key does NOT double-post
        $service = app(GoodsReceiptService::class);
        $service->post($receipt, $this->nurse, 'idem-gr-001');
        $this->assertSame('200.0000', number_format((float) $batch->fresh()->qty_remaining, 4, '.', ''));

        // Posted document can be edited safely and adjusts stock accurately
        $this->actingAs($this->nurse)
            ->put("/transactions/goods-receipts/{$receipt->id}", [
                'supplier_id' => $this->supplier->id,
                'receipt_date' => today()->toDateString(),
                'items' => [
                    [
                        'item_id' => $this->equipment->id,
                        'input_unit_id' => $this->pcs->id,
                        'input_qty' => 5,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame('0.0000', number_format((float) $batch->fresh()->qty_remaining, 4, '.', ''));
        $this->assertSame('5.0000', number_format((float) $eqBalance->fresh()->qty_on_hand, 4, '.', ''));

        // Deleting an untouched posted receipt removes it and restores stock to 0
        $this->actingAs($this->nurse)
            ->delete("/transactions/goods-receipts/{$receipt->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
        $this->assertSame('0.0000', number_format((float) $eqBalance->fresh()->qty_on_hand, 4, '.', ''));

        // Deleting a posted receipt whose stock was already partially consumed is blocked
        $gr2 = $service->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 20,
                    'batch_number' => 'BATCH-LOCK-DEL',
                    'expiry_date' => today()->addMonths(6)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $service->post($gr2, $this->nurse);

        $issueService = app(GoodsIssueService::class);
        $gi = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                ['item_id' => $this->medicine->id, 'input_unit_id' => $this->tab->id, 'input_qty' => 5],
            ],
        ], $this->nurse);
        $issueService->post($gi, $this->nurse);

        $this->actingAs($this->nurse)
            ->delete("/transactions/goods-receipts/{$gr2->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('goods_receipts', ['id' => $gr2->id]);
    }

    public function test_enforces_expiry_and_auto_generates_batch_for_self_restock(): void
    {
        $this->actingAs($this->nurse)
            ->post('/transactions/goods-receipts', [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'input_qty' => 10,
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.0.expiry_date');

        $expiry = today()->addMonths(8)->toDateString();
        $this->actingAs($this->nurse)
            ->post('/transactions/goods-receipts', [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'post_now' => true,
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'input_qty' => 10,
                        'expiry_date' => $expiry,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $receipt = GoodsReceipt::query()->latest('id')->firstOrFail();
        $this->assertNull($receipt->supplier_id);
        $this->assertSame('Gudang Umum', $receipt->source_name);
        $this->assertSame(DocumentStatus::POSTED, $receipt->status);

        $expectedBatchCode = 'EXP-'.today()->addMonths(8)->format('Ymd');
        $this->assertDatabaseHas('item_batches', [
            'item_id' => $this->medicine->id,
            'batch_number' => $expectedBatchCode,
        ]);
    }

    public function test_reversal_succeeds_when_untouched_and_blocks_when_stock_already_issued(): void
    {
        $receiptService = app(GoodsReceiptService::class);
        $issueService = app(GoodsIssueService::class);

        $receipt = $receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 50,
                    'batch_number' => 'BATCH-REV-1',
                    'expiry_date' => today()->addMonths(6)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($receipt, $this->nurse, 'idem-rev-gr');

        // Issue 10 tablets so reversal of 50 must be BLOCKED
        $issue = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 10,
                ],
            ],
        ], $this->nurse);
        $issueService->post($issue, $this->nurse, 'idem-rev-gi');

        try {
            $receiptService->reverse($receipt->fresh(), 'Salah input jumlah', $this->nurse);
            $this->fail('Expected ValidationException when reversing receipt with partially consumed stock.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        // Reverse the issue first, then reversing receipt succeeds
        $issueService->reverse($issue->fresh(), 'Batal pemakaian', $this->nurse);
        $reversed = $receiptService->reverse($receipt->fresh(), 'Salah input jumlah', $this->nurse);

        $this->assertSame(DocumentStatus::REVERSED, $reversed->status);
        $this->assertSame('Salah input jumlah', $reversed->reversal_reason);
        $batch = ItemBatch::query()->where('batch_number', 'BATCH-REV-1')->firstOrFail();
        $this->assertSame('0.0000', number_format((float) $batch->qty_remaining, 4, '.', ''));
    }

    public function test_backdated_goods_receipt_records_stock_movement_on_receipt_date(): void
    {
        $receiptService = app(GoodsReceiptService::class);
        $initialDate = '2026-11-15';
        $updatedDate = '2026-11-20';
        $expiryDate = today()->addMonths(6)->toDateString();

        $receipt = $receiptService->createDraft([
            'supplier_id' => $this->supplier->id,
            'receipt_date' => $initialDate,
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 25,
                    'batch_number' => 'BATCH-BACKDATE-1',
                    'expiry_date' => $expiryDate,
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($receipt, $this->nurse);

        $movement = StockMovement::query()
            ->where('reference_type', 'goods_receipt')
            ->where('reference_id', $receipt->id)
            ->where('movement_type', MovementType::RECEIPT->value)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame($initialDate, $movement->moved_at?->toDateString());

        $receiptService->updateDraft($receipt->fresh(), [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => $updatedDate,
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 30,
                    'batch_number' => 'BATCH-BACKDATE-1',
                    'expiry_date' => $expiryDate,
                ],
            ],
        ], null, $this->nurse);

        $latestMovement = StockMovement::query()
            ->where('reference_type', 'goods_receipt')
            ->where('reference_id', $receipt->id)
            ->where('movement_type', MovementType::RECEIPT->value)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame($updatedDate, $latestMovement->moved_at?->toDateString());
    }

    public function test_editing_only_receipt_date_on_posted_receipt_syncs_movement_date_even_when_partially_consumed(): void
    {
        $receiptService = app(GoodsReceiptService::class);
        $issueService = app(GoodsIssueService::class);
        $expiryDate = today()->addMonths(6)->toDateString();
        $newReceiptDate = '2026-10-01';

        $receipt = $receiptService->createDraft([
            'source_name' => 'Gudang Umum',
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 25,
                    'expiry_date' => $expiryDate,
                ],
            ],
        ], null, $this->nurse);
        $receipt = $receiptService->post($receipt, $this->nurse);

        $originalMovement = StockMovement::query()
            ->where('reference_type', 'goods_receipt')
            ->where('reference_id', $receipt->id)
            ->where('movement_type', MovementType::RECEIPT->value)
            ->firstOrFail();
        $originalTime = $originalMovement->moved_at?->format('H:i:s');

        // Partially consume stock so a rollback would be blocked if linesChanged were falsely true.
        $issue = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_unit_id' => $this->tab->id,
                    'input_qty' => 5,
                ],
            ],
        ], $this->nurse);
        $issueService->post($issue, $this->nurse);

        // Simulate exact UI payload from GoodsReceipts/Index.vue (no batch_number field).
        $this->actingAs($this->nurse)
            ->put(route('transactions.goods-receipts.update', $receipt->id), [
                'receipt_date' => $newReceiptDate,
                'source_name' => 'Gudang Umum',
                'notes' => null,
                'post_now' => true,
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'input_unit_id' => $this->tab->id,
                        'input_qty' => 25,
                        'expiry_date' => $expiryDate,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame($newReceiptDate, $receipt->fresh()->receipt_date?->toDateString());

        $updatedMovement = $originalMovement->fresh();
        $this->assertSame($newReceiptDate, $updatedMovement->moved_at?->toDateString());
        $this->assertSame($originalTime, $updatedMovement->moved_at?->format('H:i:s'));

        $batch = ItemBatch::query()->whereKey($receipt->items()->firstOrFail()->batch_id)->firstOrFail();
        $this->assertSame($newReceiptDate, $batch->received_date?->toDateString());
        $this->assertSame('20.0000', number_format((float) $batch->qty_remaining, 4, '.', ''));

        $this->actingAs($this->nurse)
            ->get('/dashboard?range=month&year=2026&month=10')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('range', 'month')
                ->where('year', 2026)
                ->where('month', 10)
                ->where('charts.stockFlow.stock_in.0', 25)
            );
    }
}
