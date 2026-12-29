<?php

namespace Tests\Feature\Export;

use App\Models\FirstAidKit;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\User;
use App\Services\Export\TabularExportService;
use App\Services\FirstAid\FirstAidKitService;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private FirstAidKit $kit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create(['name' => 'Ns. Test']);
        $this->nurse->assignRole('perawat');

        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $medicine = Item::query()->create([
            'sku' => 'OBT-EXP01',
            'name' => 'Paracetamol 500mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 25,
        ]);

        $receiptService = app(GoodsReceiptService::class);
        $draft = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Umum',
            'items' => [
                [
                    'item_id' => $medicine->id,
                    'input_qty' => 20,
                    'expiry_date' => today()->addDays(20)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($draft, $this->nurse);

        $issueService = app(GoodsIssueService::class);
        $issue = $issueService->createDraft([
            'issue_date' => today()->toDateString(),
            'issue_type' => 'clinic_use',
            'recipient_unit' => 'Pelayanan Shift 1',
            'items' => [
                [
                    'item_id' => $medicine->id,
                    'input_qty' => 5,
                ],
            ],
        ], $this->nurse);
        $issueService->post($issue, $this->nurse);

        $p3kService = app(FirstAidKitService::class);
        $this->kit = $p3kService->createKit([
            'name' => 'P3K Area Produksi',
            'location' => 'Gedung A',
            'items' => [
                ['item_id' => $medicine->id, 'standard_qty' => 10, 'current_qty' => 6],
            ],
        ], $this->nurse);

        $p3kService->recordInspection($this->kit, [
            'inspected_at' => today()->toDateString(),
            'seal_intact' => true,
            'items' => [
                ['item_id' => $medicine->id, 'actual_qty' => 6, 'expired_or_damaged_qty' => 0],
            ],
        ], $this->nurse);

        $p3kService->refillKit($this->kit, [
            'refilled_at' => today()->toDateString(),
            'items' => [
                ['item_id' => $medicine->id, 'qty' => 4],
            ],
        ], $this->nurse);
    }

    public function test_exports_all_report_types_in_pdf_xlsx_and_csv(): void
    {
        $types = [
            'stocks' => 'Paracetamol 500mg',
            'low_stock' => 'Paracetamol 500mg',
            'expiry' => 'Paracetamol 500mg',
            'movements' => 'Paracetamol 500mg',
            'goods_receipts' => 'Gudang Umum',
            'goods_issues' => 'Pelayanan Shift 1',
            'first_aid_kits' => 'P3K Area Produksi',
        ];

        foreach ($types as $type => $expectedText) {
            // PDF
            $pdf = $this->actingAs($this->nurse)->get("/exports/{$type}?format=pdf");
            $pdf->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

            // XLSX
            $xlsx = $this->actingAs($this->nurse)->get("/exports/{$type}?format=xlsx");
            $xlsx->assertOk();
            $this->assertStringContainsString(
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                (string) $xlsx->headers->get('content-type')
            );
            $xlsxFile = $xlsx->baseResponse->getFile()->getPathname();
            $xlsxContent = (string) file_get_contents($xlsxFile);
            $this->assertStringStartsWith('PK', $xlsxContent);

            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($xlsxFile) === true);
            $this->assertNotFalse($zip->getFromName('xl/styles.xml'));
            $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('mergeCells', $sheetXml);
            $this->assertStringContainsString('autoFilter', $sheetXml);
            $this->assertStringContainsString('state="frozen"', $sheetXml);
            $zip->close();
            @unlink($xlsxFile);

            // CSV
            $csv = $this->actingAs($this->nurse)->get("/exports/{$type}?format=csv");
            $csv->assertOk();
            $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
            $csvContent = $csv->streamedContent();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
            $this->assertStringContainsString($expectedText, $csvContent);
        }

        // Single Kotak P3K export
        $singleP3k = $this->actingAs($this->nurse)->get("/exports/first_aid_kits?format=csv&kit_id={$this->kit->id}");
        $singleP3k->assertOk();
        $this->assertStringContainsString('Paracetamol 500mg', $singleP3k->streamedContent());

        // Recorded in export_jobs and audit_logs
        $this->assertDatabaseCount('export_jobs', 22);
        $this->assertDatabaseHas('audit_logs', ['event' => 'report.exported']);
    }

    public function test_export_enforces_authorization_and_validates_params(): void
    {
        $role = Role::query()->firstOrCreate(['name' => 'viewer_no_export', 'guard_name' => 'web']);
        $role->syncPermissions(['dashboard.view']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)
            ->get('/exports/stocks?format=pdf')
            ->assertForbidden();

        $this->actingAs($this->nurse)
            ->get('/exports/unknown-report?format=pdf')
            ->assertNotFound();

        $this->actingAs($this->nurse)
            ->get('/exports/stocks?format=docx')
            ->assertStatus(422);
    }

    public function test_export_enforces_per_report_module_permissions(): void
    {
        $purchasing = User::factory()->create();
        $purchasing->assignRole('purchasing');

        // Purchasing has reports.export + goods_receipts.view, NOT patient_visits.view or stocks.view
        $this->actingAs($purchasing)
            ->get('/exports/patient_visits?format=csv')
            ->assertForbidden();

        $this->actingAs($purchasing)
            ->get('/exports/stocks?format=csv')
            ->assertForbidden();

        $this->actingAs($purchasing)
            ->get('/exports/goods_receipts?format=csv')
            ->assertOk();
    }

    public function test_csv_export_neutralizes_formula_injection_payloads(): void
    {
        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $evilItem = Item::query()->create([
            'sku' => 'OBT-CSV01',
            'name' => "+1+cmd|'/C calc'!A0",
            'category_id' => $obatCat->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
            'min_stock' => 10,
        ]);

        $formulaItem = Item::query()->create([
            'sku' => 'OBT-CSV02',
            'name' => '=SUM(A1:A2)',
            'category_id' => $obatCat->id,
            'base_unit_id' => $tab->id,
            'item_type' => 'medicine',
            'min_stock' => 10,
        ]);

        $service = app(TabularExportService::class);
        $reflection = new \ReflectionMethod($service, 'sanitizeSpreadsheetCell');

        $this->assertSame("'+1+cmd|'/C calc'!A0", $reflection->invoke($service, $evilItem->name));
        $this->assertSame("'=SUM(A1:A2)", $reflection->invoke($service, $formulaItem->name));
        $this->assertSame("'  =SUM(A1:A2)", $reflection->invoke($service, '  =SUM(A1:A2)'));
        $this->assertSame('-5', $reflection->invoke($service, '-5'));
        $this->assertSame('+10.5', $reflection->invoke($service, '+10.5'));
    }
}
