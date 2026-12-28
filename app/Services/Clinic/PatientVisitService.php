<?php

namespace App\Services\Clinic;

use App\Enums\IssueType;
use App\Models\GoodsIssue;
use App\Models\Item;
use App\Models\PatientVisit;
use App\Models\PatientVisitItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\GoodsIssueService;
use App\Services\Inventory\UnitConversionService;
use App\Services\Numbering\DocumentNumberGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatientVisitService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly GoodsIssueService $goodsIssueService,
        private readonly UnitConversionService $unitConversionService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVisit(array $data, User $actor): PatientVisit
    {
        return DB::transaction(function () use ($data, $actor): PatientVisit {
            $visitDate = Carbon::parse((string) $data['visit_date']);
            $checkInTime = $this->normalizeTime($data['check_in_time'] ?? null);
            $checkOutTime = $this->normalizeTime($data['check_out_time'] ?? null);
            $visitNumber = $this->numberGenerator->next('prefix_patient_visit', 'KUN', $visitDate);

            $employeeName = trim((string) $data['employee_name']);
            $department = $this->nullableTrim($data['department'] ?? null);
            $complaint = trim((string) $data['complaint']);
            $treatmentNotes = $this->nullableTrim($data['treatment_notes'] ?? null);
            $items = $this->prepareVisitItems($this->filterPositiveItems($data['items'] ?? []));

            $goodsIssueId = null;
            if ($items !== []) {
                $issue = $this->createAndPostIssue(
                    visitDate: $visitDate,
                    visitNumber: $visitNumber,
                    employeeName: $employeeName,
                    department: $department,
                    complaint: $complaint,
                    items: $items,
                    actor: $actor,
                );
                $goodsIssueId = $issue->id;
            }

            $visit = PatientVisit::query()->create([
                'visit_number' => $visitNumber,
                'visit_date' => $visitDate->toDateString(),
                'check_in_time' => $checkInTime,
                'check_out_time' => $checkOutTime,
                'employee_name' => $employeeName,
                'employee_id_number' => $this->nullableTrim($data['employee_id_number'] ?? null),
                'department' => $department,
                'complaint' => $complaint,
                'treatment_notes' => $treatmentNotes,
                'goods_issue_id' => $goodsIssueId,
                'handled_by' => $actor->id,
            ]);

            foreach ($items as $line) {
                PatientVisitItem::query()->create([
                    'patient_visit_id' => $visit->id,
                    'item_id' => $line['item_id'],
                    'input_unit_id' => $line['input_unit_id'],
                    'input_qty' => $line['input_qty'],
                    'conversion_factor' => $line['conversion_factor'],
                    'qty' => $line['base_qty'],
                    'dosage_notes' => $line['dosage_notes'],
                ]);
            }

            $this->auditLogger->log(
                event: 'patient_visit.created',
                auditable: $visit,
                newValues: [
                    'visit_number' => $visit->visit_number,
                    'check_in_time' => $visit->check_in_time,
                    'check_out_time' => $visit->check_out_time,
                    'employee_name' => $visit->employee_name,
                    'department' => $visit->department,
                    'items_count' => count($items),
                ],
                actor: $actor,
            );

            return $visit->load(['items.item.baseUnit', 'items.inputUnit', 'goodsIssue', 'handler:id,name']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateVisit(PatientVisit $visit, array $data, User $actor): PatientVisit
    {
        return DB::transaction(function () use ($visit, $data, $actor): PatientVisit {
            $locked = PatientVisit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $oldValues = $locked->only(['visit_date', 'check_in_time', 'check_out_time', 'employee_name', 'employee_id_number', 'department', 'complaint', 'treatment_notes']);

            $visitDate = Carbon::parse((string) $data['visit_date']);
            $checkInTime = $this->normalizeTime($data['check_in_time'] ?? null);
            $checkOutTime = $this->normalizeTime($data['check_out_time'] ?? null);
            $employeeName = trim((string) $data['employee_name']);
            $department = $this->nullableTrim($data['department'] ?? null);
            $complaint = trim((string) $data['complaint']);
            $treatmentNotes = $this->nullableTrim($data['treatment_notes'] ?? null);
            $items = $this->prepareVisitItems($this->filterPositiveItems($data['items'] ?? []));

            $existingIssue = $locked->goods_issue_id
                ? GoodsIssue::query()->whereKey($locked->goods_issue_id)->first()
                : null;

            $recipientLabel = $department ? "{$employeeName} ({$department})" : $employeeName;
            $issueNotes = "Keluhan: {$complaint}";
            $goodsIssueId = $locked->goods_issue_id;

            if ($existingIssue && $items !== []) {
                $this->goodsIssueService->updateDraft($existingIssue, [
                    'issue_date' => $visitDate->toDateString(),
                    'issue_type' => IssueType::CLINIC_USE->value,
                    'recipient_unit' => $recipientLabel,
                    'reference_code' => $locked->visit_number,
                    'notes' => $issueNotes,
                    'items' => array_map(fn (array $line): array => [
                        'item_id' => $line['item_id'],
                        'input_unit_id' => $line['input_unit_id'],
                        'input_qty' => (float) $line['input_qty'],
                    ], $items),
                ], $actor, allowLinkedVisitEdit: true);
            } elseif ($existingIssue && $items === []) {
                $locked->forceFill(['goods_issue_id' => null])->save();
                $goodsIssueId = null;
                $this->goodsIssueService->deleteDraft($existingIssue, $actor);
            } elseif (! $existingIssue && $items !== []) {
                $newIssue = $this->createAndPostIssue(
                    visitDate: $visitDate,
                    visitNumber: $locked->visit_number,
                    employeeName: $employeeName,
                    department: $department,
                    complaint: $complaint,
                    items: $items,
                    actor: $actor,
                );
                $goodsIssueId = $newIssue->id;
            }

            $locked->forceFill([
                'visit_date' => $visitDate->toDateString(),
                'check_in_time' => $checkInTime,
                'check_out_time' => $checkOutTime,
                'employee_name' => $employeeName,
                'employee_id_number' => $this->nullableTrim($data['employee_id_number'] ?? null),
                'department' => $department,
                'complaint' => $complaint,
                'treatment_notes' => $treatmentNotes,
                'goods_issue_id' => $goodsIssueId,
            ])->save();

            $locked->items()->delete();
            foreach ($items as $line) {
                PatientVisitItem::query()->create([
                    'patient_visit_id' => $locked->id,
                    'item_id' => $line['item_id'],
                    'input_unit_id' => $line['input_unit_id'],
                    'input_qty' => $line['input_qty'],
                    'conversion_factor' => $line['conversion_factor'],
                    'qty' => $line['base_qty'],
                    'dosage_notes' => $line['dosage_notes'],
                ]);
            }

            $this->auditLogger->log(
                event: 'patient_visit.updated',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: array_merge(
                    $locked->only(['visit_date', 'check_in_time', 'check_out_time', 'employee_name', 'employee_id_number', 'department', 'complaint', 'treatment_notes']),
                    ['items_count' => count($items)]
                ),
                actor: $actor,
            );

            return $locked->load(['items.item.baseUnit', 'items.inputUnit', 'goodsIssue', 'handler:id,name']);
        });
    }

    public function recordCheckOut(PatientVisit $visit, ?string $checkOutTime, User $actor): PatientVisit
    {
        return DB::transaction(function () use ($visit, $checkOutTime, $actor): PatientVisit {
            $locked = PatientVisit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $oldValues = $locked->only(['check_out_time']);
            $resolvedTime = $this->normalizeTime($checkOutTime) ?? now()->format('H:i');

            $locked->forceFill([
                'check_out_time' => $resolvedTime,
            ])->save();

            $this->auditLogger->log(
                event: 'patient_visit.checked_out',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: ['check_out_time' => $resolvedTime],
                actor: $actor,
            );

            return $locked->load(['items.item.baseUnit', 'items.inputUnit', 'goodsIssue', 'handler:id,name']);
        });
    }

    public function deleteVisit(PatientVisit $visit, User $actor): void
    {
        DB::transaction(function () use ($visit, $actor): void {
            $locked = PatientVisit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $issue = $locked->goods_issue_id
                ? GoodsIssue::query()->whereKey($locked->goods_issue_id)->first()
                : null;

            $oldValues = $locked->only(['visit_number', 'employee_name', 'department', 'complaint']);
            $locked->items()->delete();
            $locked->delete();

            if ($issue) {
                $this->goodsIssueService->deleteDraft($issue, $actor);
            }

            $this->auditLogger->log(
                event: 'patient_visit.deleted',
                auditable: $locked,
                oldValues: $oldValues,
                actor: $actor,
            );
        });
    }

    /**
     * @param  array<int, array{item_id: int, input_unit_id: int, input_qty: string, conversion_factor: string, base_qty: string, dosage_notes: string|null}>  $items
     */
    private function createAndPostIssue(
        Carbon $visitDate,
        string $visitNumber,
        string $employeeName,
        ?string $department,
        string $complaint,
        array $items,
        User $actor,
    ): GoodsIssue {
        $recipientLabel = $department ? "{$employeeName} ({$department})" : $employeeName;

        $draft = $this->goodsIssueService->createDraft([
            'issue_date' => $visitDate->toDateString(),
            'issue_type' => IssueType::CLINIC_USE->value,
            'recipient_unit' => $recipientLabel,
            'reference_code' => $visitNumber,
            'notes' => "Keluhan: {$complaint}",
            'items' => array_map(fn (array $line): array => [
                'item_id' => $line['item_id'],
                'input_unit_id' => $line['input_unit_id'],
                'input_qty' => (float) $line['input_qty'],
            ], $items),
        ], $actor);

        return $this->goodsIssueService->post($draft, $actor);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array{item_id: int, input_unit_id: int, input_qty: string, conversion_factor: string, base_qty: string, dosage_notes: string|null}>
     */
    private function prepareVisitItems(array $rawItems): array
    {
        $prepared = [];

        foreach ($rawItems as $index => $line) {
            $item = Item::query()->find((int) ($line['item_id'] ?? 0));

            if (! $item || ! $item->is_active) {
                throw ValidationException::withMessages([
                    "items.{$index}.item_id" => 'Obat/barang tidak ditemukan atau sudah nonaktif.',
                ]);
            }

            $unitId = isset($line['input_unit_id']) && $line['input_unit_id'] !== '' && $line['input_unit_id'] !== null
                ? (int) $line['input_unit_id']
                : (int) $item->base_unit_id;
            $unit = Unit::query()->find($unitId);

            if (! $unit || ! $unit->is_active) {
                throw ValidationException::withMessages([
                    "items.{$index}.input_unit_id" => 'Satuan tidak ditemukan atau sudah nonaktif.',
                ]);
            }

            $converted = $this->unitConversionService->toBaseQty($item, $unit, $line['qty']);

            $prepared[] = [
                'item_id' => $item->id,
                'input_unit_id' => $unit->id,
                'input_qty' => number_format((float) $line['qty'], 4, '.', ''),
                'conversion_factor' => $converted['conversion_factor'],
                'base_qty' => $converted['base_qty'],
                'dosage_notes' => $this->nullableTrim($line['dosage_notes'] ?? null),
            ];
        }

        return $prepared;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function filterPositiveItems(array $rawItems): array
    {
        return array_values(array_filter(
            $rawItems,
            fn (array $line): bool => ! empty($line['item_id']) && isset($line['qty']) && (float) $line['qty'] > 0
        ));
    }

    private function normalizeTime(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);

        return $trimmed === null ? null : substr($trimmed, 0, 5);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
