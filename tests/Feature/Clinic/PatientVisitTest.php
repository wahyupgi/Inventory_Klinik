<?php

namespace Tests\Feature\Clinic;

use App\Enums\IssueType;
use App\Models\GoodsIssue;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PatientVisit;
use App\Models\StockMovement;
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

    public function test_supports_unit_conversions_across_item_receipt_visit_and_export(): void
    {
        $obatCat = ItemCategory::query()->where('code', 'CAT-OBAT')->firstOrFail();
        $strip = Unit::query()->where('code', 'STRIP')->firstOrFail();
        $box = Unit::query()->where('code', 'BOX')->firstOrFail();

        // 1. Create medicine with 1 STRIP = 10 TAB and 1 BOX = 100 TAB
        $this->actingAs($this->nurse)
            ->post(route('master.items.store'), [
                'name' => 'Amoxicillin 500mg',
                'category_id' => $obatCat->id,
                'base_unit_id' => $this->tab->id,
                'item_type' => 'medicine',
                'min_stock' => 20,
                'track_expiry' => true,
                'unit_conversions' => [
                    ['from_unit_id' => $strip->id, 'conversion_factor' => 10],
                    ['from_unit_id' => $box->id, 'conversion_factor' => 100],
                ],
            ])
            ->assertSessionHas('success');

        $amox = Item::query()->where('name', 'Amoxicillin 500mg')->firstOrFail();

        // Verify stocks & patient-visits Inertia pages expose the unit conversions
        $this->actingAs($this->nurse)
            ->get(route('inventory.stocks.index', ['search' => 'Amoxicillin']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('stocks.data.0.unit_conversions', 2)
            );

        $this->actingAs($this->nurse)
            ->get(route('patient-visits.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('availableItems')
                ->where('availableItems', function ($items) use ($amox, $strip, $box): bool {
                    $found = collect($items)->firstWhere('id', $amox->id);
                    if (! $found) {
                        return false;
                    }
                    $unitIds = collect($found['units'])->pluck('id')->all();

                    return in_array($this->tab->id, $unitIds, true)
                        && in_array($strip->id, $unitIds, true)
                        && in_array($box->id, $unitIds, true);
                })
            );

        // 2. Receive 1 BOX via goods-receipts -> adds 100 TAB
        $this->actingAs($this->nurse)
            ->post(route('transactions.goods-receipts.store'), [
                'receipt_date' => today()->toDateString(),
                'source_name' => 'Gudang Umum',
                'post_now' => true,
                'items' => [
                    [
                        'item_id' => $amox->id,
                        'input_unit_id' => $box->id,
                        'input_qty' => 1,
                        'expiry_date' => today()->addDays(120)->toDateString(),
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame(100.0, (float) ItemBatch::query()->where('item_id', $amox->id)->sum('qty_remaining'));

        // 3. Record patient visit giving 1 STRIP -> deducts 10 TAB (90 TAB remaining)
        $this->actingAs($this->nurse)
            ->post(route('patient-visits.store'), [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Rina Kartika',
                'department' => 'Produksi',
                'complaint' => 'Radang tenggorokan',
                'items' => [
                    [
                        'item_id' => $amox->id,
                        'input_unit_id' => $strip->id,
                        'qty' => 1,
                        'dosage_notes' => '3x1 habiskan',
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $visit = PatientVisit::query()->with('items')->where('employee_name', 'Rina Kartika')->firstOrFail();
        $line = $visit->items->firstOrFail();

        $this->assertSame($strip->id, (int) $line->input_unit_id);
        $this->assertSame(1.0, (float) $line->input_qty);
        $this->assertSame(10.0, (float) $line->conversion_factor);
        $this->assertSame(10.0, (float) $line->qty);
        $this->assertSame(90.0, (float) ItemBatch::query()->where('item_id', $amox->id)->sum('qty_remaining'));

        // CSV export shows "1 STRIP"
        $csv = $this->actingAs($this->nurse)->get('/exports/patient_visits?format=csv');
        $csv->assertOk();
        $csvContent = $csv->streamedContent();
        $this->assertStringContainsString('Amoxicillin 500mg (1 STRIP)', $csvContent);

        // 4. Edit visit from 1 STRIP (10 TAB) to 3 TAB -> restores 7 TAB (97 TAB remaining)
        $this->actingAs($this->nurse)
            ->put(route('patient-visits.update', $visit->id), [
                'visit_date' => today()->toDateString(),
                'employee_name' => 'Rina Kartika',
                'department' => 'Produksi',
                'complaint' => 'Radang tenggorokan',
                'items' => [
                    [
                        'item_id' => $amox->id,
                        'input_unit_id' => $this->tab->id,
                        'qty' => 3,
                        'dosage_notes' => '3x1',
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $updatedLine = $visit->fresh()->items()->firstOrFail();
        $this->assertSame($this->tab->id, (int) $updatedLine->input_unit_id);
        $this->assertSame(3.0, (float) $updatedLine->input_qty);
        $this->assertSame(1.0, (float) $updatedLine->conversion_factor);
        $this->assertSame(3.0, (float) $updatedLine->qty);
        $this->assertSame(97.0, (float) ItemBatch::query()->where('item_id', $amox->id)->sum('qty_remaining'));
    }

    public function test_backdated_patient_visit_records_stock_movement_on_visit_date_and_shows_in_dashboard_month(): void
    {
        $visitDate = '2026-11-28';

        $this->actingAs($this->nurse)
            ->post(route('patient-visits.store'), [
                'visit_date' => $visitDate,
                'employee_name' => 'Siti Aminah',
                'department' => 'QA',
                'complaint' => 'Pusing',
                'items' => [
                    [
                        'item_id' => $this->medicine->id,
                        'input_unit_id' => $this->tab->id,
                        'qty' => 2,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $visit = PatientVisit::query()->where('employee_name', 'Siti Aminah')->firstOrFail();
        $movement = StockMovement::query()
            ->where('reference_type', 'goods_issue')
            ->where('reference_id', $visit->goods_issue_id)
            ->firstOrFail();

        $this->assertSame($visitDate, $movement->moved_at?->toDateString());

        $this->actingAs($this->nurse)
            ->get('/dashboard?range=month&year=2026&month=11')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('range', 'month')
                ->where('year', 2026)
                ->where('month', 11)
                ->where('charts.visitTrend.total.27', 1)
                ->where('charts.stockFlow.stock_out.27', 2)
                ->where('charts.topMedicines.0.name', $this->medicine->name)
                ->where('charts.topMedicines.0.qty', 2)
            );
    }

    public function test_patient_visits_export_orders_chronologically_from_oldest_to_newest(): void
    {
        $entries = [
            [
                'visit_date' => '2026-11-30',
                'check_in_time' => '09:00',
                'employee_name' => 'Pasien Akhir Bulan',
                'complaint' => 'Batuk',
            ],
            [
                'visit_date' => '2026-11-15',
                'check_in_time' => '14:30',
                'employee_name' => 'Pasien Siang',
                'complaint' => 'Pusing',
            ],
            [
                'visit_date' => '2026-11-15',
                'check_in_time' => null,
                'employee_name' => 'Pasien Tanpa Jam',
                'complaint' => 'Lemas',
            ],
            [
                'visit_date' => '2026-11-15',
                'check_in_time' => '08:15',
                'employee_name' => 'Pasien Pagi',
                'complaint' => 'Demam',
            ],
            [
                'visit_date' => '2026-11-01',
                'check_in_time' => '10:00',
                'employee_name' => 'Pasien Awal Bulan',
                'complaint' => 'Sakit kepala',
            ],
        ];

        foreach ($entries as $entry) {
            $payload = [
                'visit_date' => $entry['visit_date'],
                'employee_name' => $entry['employee_name'],
                'complaint' => $entry['complaint'],
                'items' => [],
            ];
            if ($entry['check_in_time'] !== null) {
                $payload['check_in_time'] = $entry['check_in_time'];
            }

            $this->actingAs($this->nurse)
                ->post(route('patient-visits.store'), $payload)
                ->assertSessionHas('success');
        }

        $csv = $this->actingAs($this->nurse)->get('/exports/patient_visits?format=csv&month=2026-11');
        $csv->assertOk();

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $csv->streamedContent()) ?? '';
        $lines = array_values(array_filter(
            preg_split('/\r\n|\r|\n/', trim($content)) ?: [],
            fn (string $line): bool => $line !== ''
        ));

        // Skip header row
        $rows = array_map(fn (string $line): array => str_getcsv($line), array_slice($lines, 1));

        $this->assertCount(5, $rows);

        $expectedOrder = [
            ['1', 'Pasien Awal Bulan', '10:00'],
            ['2', 'Pasien Pagi', '08:15'],
            ['3', 'Pasien Siang', '14:30'],
            ['4', 'Pasien Tanpa Jam', "'-"],
            ['5', 'Pasien Akhir Bulan', '09:00'],
        ];

        foreach ($expectedOrder as $idx => [$expectedNo, $expectedName, $expectedCheckIn]) {
            $this->assertSame($expectedNo, $rows[$idx][0]);
            $this->assertSame($expectedCheckIn, $rows[$idx][2]);
            $this->assertSame($expectedName, $rows[$idx][5]);
        }
    }
}
