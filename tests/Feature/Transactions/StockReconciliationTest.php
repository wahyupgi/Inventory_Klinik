<?php

namespace Tests\Feature\Transactions;

use App\Enums\IssueType;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_passes_after_receipts_issues_and_reversals_and_detects_tampering(): void
    {
        $this->seed(DatabaseSeeder::class);

        $nurse = User::factory()->create();
        $nurse->assignRole('perawat');

        $supplier = Supplier::query()->create([
            'code' => 'SUP-REC01',
            'name' => 'PT Reconcile Medika',
            'is_active' => true,
        ]);

        $cat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $item = Item::query()->create([
            'sku' => 'OBT-REC01',
            'name' => 'Vitamin C 500mg',
            'category_id' => $cat->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
        ]);

        $receiptService = app(GoodsReceiptService::class);
        $issueService = app(GoodsIssueService::class);

        $gr = $receiptService->createDraft([
            'supplier_id' => $supplier->id,
            'receipt_date' => today()->toDateString(),
            'items' => [
                [
                    'item_id' => $item->id,
                    'input_unit_id' => $tab->id,
                    'input_qty' => 100,
                    'batch_number' => 'B-REC-1',
                    'expiry_date' => today()->addDays(60)->toDateString(),
                ],
                [
                    'item_id' => $item->id,
                    'input_unit_id' => $tab->id,
                    'input_qty' => 80,
                    'batch_number' => 'B-REC-2',
                    'expiry_date' => today()->addDays(180)->toDateString(),
                ],
            ],
        ], null, $nurse);
        $receiptService->post($gr, $nurse);

        $gi1 = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'items' => [
                ['item_id' => $item->id, 'input_unit_id' => $tab->id, 'input_qty' => 120],
            ],
        ], $nurse);
        $issueService->post($gi1, $nurse);

        $issueService->reverse($gi1->fresh(), 'Salah input pasien unit', $nurse);

        $this->artisan('inventory:reconcile-stock')->assertSuccessful();

        // Manually tamper balance to ensure reconciliation catches discrepancies
        $balance = StockBalance::query()->firstOrFail();
        $balance->forceFill(['qty_on_hand' => '999.0000'])->save();

        $this->artisan('inventory:reconcile-stock')->assertFailed();
    }
}
