<?php

namespace Tests\Feature\Clinic;

use App\Enums\IssueType;
use App\Models\GoodsIssue;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PatientVisit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\GoodsReceiptService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PatientVisitTest extends TestCase
{
    use RefreshDatabase;

    private User $nurse;

    private Item $medicine;

    private Unit $tab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nurse = User::factory()->create(['name' => 'Ns. Evi']);
        $this->nurse->assignRole('perawat');

        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $this->tab = Unit::query()->where('code', 'TAB')->firstOrFail();

        $this->medicine = Item::query()->create([
            'sku' => 'OBT-VIS01',
            'name' => 'Paracetamol 500mg',
            'category_id' => $obatCat->id,
            'base_unit_id' => $this->tab->id,
            'item_type' => 'medicine',
            'track_batch' => true,
            'track_expiry' => true,
            'min_stock' => 10,
        ]);

        $receiptService = app(GoodsReceiptService::class);
        $draft = $receiptService->createDraft([
            'receipt_date' => today()->toDateString(),
            'source_name' => 'Gudang Umum',
            'items' => [
                [
                    'item_id' => $this->medicine->id,
                    'input_qty' => 20,
                    'expiry_date' => today()->addDays(40)->toDateString(),
                ],
                [
                    'item_id' => $this->medicine->id,
                    'input_qty' => 20,
                    'expiry_date' => today()->addDays(180)->toDateString(),
                ],
            ],
        ], null, $this->nurse);
        $receiptService->post($draft, $this->nurse);
    }

    public function test_index_renders_and_records_visit_without_medicine(): void
    {
        $this->actingAs($this->nurse)
            ->get('/kunjungan-pasien')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Clinic/PatientVisits/Index'));

        $this->actingAs($this->nurse)
            ->post('/kunjungan-pasien', [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Andi Saputra',
                'employee_id_number' => 'EMP-101',
                'department' => 'Produksi',
                'complaint' => 'Pusing ringan, kurang istirahat',
                'treatment_notes' => 'Istirahat 1 jam di klinik',
                'items' => [],
            ])
            ->assertSessionHas('success');

        $visit = PatientVisit::query()->firstOrFail();
        $this->assertStringStartsWith('KUN-', $visit->visit_number);
        $this->assertNull($visit->goods_issue_id);
        $this->assertSame(40.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));
    }

    public function test_records_edits_and_deletes_visit_with_automatic_fefo_stock_sync(): void
    {
        // Create visit giving 25 tablets -> drains 20 from earliest batch, 5 from later batch
        $this->actingAs($this->nurse)
            ->post('/kunjungan-pasien', [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Siti Aminah',
                'employee_id_number' => 'EMP-202',
                'department' => 'QC / QA',
                'complaint' => 'Demam dan sakit kepala',
                'treatment_notes' => 'Kompres dan beri penurun panas',
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'qty' => 25,
                        'dosage_notes' => '3x1 setelah makan',
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $visit = PatientVisit::query()->with('items')->firstOrFail();
        $this->assertNotNull($visit->goods_issue_id);

        $issue = GoodsIssue::query()->findOrFail($visit->goods_issue_id);
        $this->assertSame(IssueType::CLINIC_USE, $issue->issue_type);
        $this->assertSame(15.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));

        // Direct edit from GoodsIssues page should be blocked
        $this->actingAs($this->nurse)
            ->put("/transactions/goods-issues/{$issue->id}", [
                'issue_date' => today()->toDateString(),
                'issue_type' => IssueType::CLINIC_USE->value,
                'items' => [
                    ['item_id' => $this->medicine->id, 'input_qty' => 10],
                ],
            ])
            ->assertSessionHas('error');

        // Edit visit reducing medicine 25 -> 10 -> total remaining stock should be 30
        $this->actingAs($this->nurse)
            ->put("/kunjungan-pasien/{$visit->id}", [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Siti Aminah',
                'employee_id_number' => 'EMP-202',
                'department' => 'QC / QA',
                'complaint' => 'Demam ringan',
                'treatment_notes' => 'Dosis dikurangi',
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'qty' => 10,
                        'dosage_notes' => '2x1',
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame(30.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));

        // Remove all medicine on edit -> stock fully restored to 40, goods_issue_id nulled
        $this->actingAs($this->nurse)
            ->put("/kunjungan-pasien/{$visit->id}", [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Siti Aminah',
                'complaint' => 'Observasi saja',
                'items' => [],
            ])
            ->assertSessionHas('success');

        $this->assertNull($visit->fresh()->goods_issue_id);
        $this->assertSame(40.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));

        // Add medicine again (6), then delete visit -> stock restored back to 40
        $this->actingAs($this->nurse)
            ->put("/kunjungan-pasien/{$visit->id}", [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Siti Aminah',
                'complaint' => 'Sakit kepala lagi',
                'items' => [
                    ['item_id' => $this->medicine->id, 'qty' => 6],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame(34.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));

        $this->actingAs($this->nurse)
            ->delete("/kunjungan-pasien/{$visit->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('patient_visits', ['id' => $visit->id]);
        $this->assertSame(40.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));
    }

    public function test_rolls_back_atomically_when_stock_insufficient(): void
    {
        $this->actingAs($this->nurse)
            ->post('/kunjungan-pasien', [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Budi Santoso',
                'complaint' => 'Nyeri otot',
                'items' => [
                    ['item_id' => $this->medicine->id, 'qty' => 999],
                ],
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, PatientVisit::query()->count());
        $this->assertSame(40.0, (float) ItemBatch::query()->where('item_id', $this->medicine->id)->sum('qty_remaining'));
    }

    public function test_exports_and_global_search_work_for_patient_visits(): void
    {
        $this->actingAs($this->nurse)
            ->post('/kunjungan-pasien', [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Dewi Lestari',
                'department' => 'HRD / GA',
                'complaint' => 'Asam lambung kambuh',
                'items' => [
                    ['item_id' => $this->medicine->id, 'qty' => 2, 'dosage_notes' => '1x1'],
                ],
            ])
            ->assertSessionHas('success');

        // Global search
        $this->actingAs($this->nurse)
            ->getJson('/search/global?q=dewi')
            ->assertOk()
            ->assertJsonCount(1, 'patient_visits')
            ->assertJsonPath('patient_visits.0.name', 'Dewi Lestari');

        // Exports: PDF, XLSX, CSV
        $pdf = $this->actingAs($this->nurse)->get('/exports/patient_visits?format=pdf');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $xlsx = $this->actingAs($this->nurse)->get('/exports/patient_visits?format=xlsx');
        $xlsx->assertOk();
        $xlsxFile = $xlsx->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith('PK', (string) file_get_contents($xlsxFile));
        @unlink($xlsxFile);

        $csv = $this->actingAs($this->nurse)->get('/exports/patient_visits?format=csv');
        $csv->assertOk();
        $csvContent = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
        $this->assertStringContainsString('Dewi Lestari', $csvContent);
        $this->assertStringContainsString('Asam lambung kambuh', $csvContent);
    }
}
