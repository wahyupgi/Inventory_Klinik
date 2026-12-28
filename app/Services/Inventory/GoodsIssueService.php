<?php

namespace App\Services\Inventory;

use App\Enums\BatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use App\Enums\MovementType;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitItem;
use App\Models\FirstAidKitRefill;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PatientVisit;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\DocumentNumberGenerator;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsIssueService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly UnitConversionService $unitConversionService,
        private readonly FefoAllocationService $fefoService,
        private readonly InventoryLedgerService $ledgerService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): GoodsIssue
    {
        return DB::transaction(function () use ($data, $actor): GoodsIssue {
            $warehouseId = (int) ($data['warehouse_id'] ?? Warehouse::defaultActive()?->id ?? 0);
            if ($warehouseId <= 0) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang aktif tidak ditemukan.',
                ]);
            }

            $issueType = IssueType::from((string) $data['issue_type']);
            $this->assertIssueTypePermission($issueType, $actor);

            $issueDate = Carbon::parse((string) $data['issue_date']);
            $issueNumber = $this->numberGenerator->next('prefix_goods_issue', 'GI', $issueDate);
            $preparedLines = $this->prepareLines($data['items'] ?? []);

            $issue = GoodsIssue::query()->create([
                'issue_number' => $issueNumber,
                'warehouse_id' => $warehouseId,
                'first_aid_kit_id' => isset($data['first_aid_kit_id']) && $data['first_aid_kit_id'] !== '' ? (int) $data['first_aid_kit_id'] : null,
                'issue_date' => $issueDate->toDateString(),
                'issue_type' => $issueType->value,
                'recipient_unit' => $this->nullableTrim($data['recipient_unit'] ?? null),
                'reference_code' => $this->nullableTrim($data['reference_code'] ?? null),
                'status' => DocumentStatus::DRAFT->value,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'created_by' => $actor->id,
            ]);

            $issue->items()->createMany($preparedLines);

            $this->auditLogger->log(
                event: 'goods_issue.created',
                auditable: $issue,
                newValues: [
                    'issue_number' => $issue->issue_number,
                    'issue_type' => $issue->issue_type->value,
                    'issue_date' => $issue->issue_date?->toDateString(),
                    'lines_count' => count($preparedLines),
                ],
                actor: $actor,
            );

            return $issue->load(['items.item.baseUnit', 'items.inputUnit', 'items.batch']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(GoodsIssue $issue, array $data, User $actor, bool $allowLinkedVisitEdit = false): GoodsIssue
    {
        return DB::transaction(function () use ($issue, $data, $actor, $allowLinkedVisitEdit): GoodsIssue {
            $locked = GoodsIssue::query()->whereKey($issue->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [DocumentStatus::DRAFT, DocumentStatus::POSTED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Catatan yang sudah dibatalkan tidak dapat diubah.',
                ]);
            }

            if ($locked->status === DocumentStatus::POSTED && $locked->issue_type === IssueType::P3K_REFILL) {
                throw ValidationException::withMessages([
                    'status' => 'Catatan isi ulang Kotak P3K tidak dapat diedit langsung. Hapus catatan ini jika perlu koreksi.',
                ]);
            }

            if (! $allowLinkedVisitEdit && PatientVisit::query()->where('goods_issue_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Catatan ini berasal dari Kunjungan Pasien. Silakan ubah dari menu Kunjungan Pasien.',
                ]);
            }

            $issueType = IssueType::from((string) $data['issue_type']);
            $this->assertIssueTypePermission($issueType, $actor);

            $oldValues = $locked->only(['issue_date', 'issue_type', 'recipient_unit', 'reference_code', 'notes']);
            $issueDate = Carbon::parse((string) $data['issue_date']);
            $preparedLines = $this->prepareLines($data['items'] ?? []);

            $isPosted = $locked->status === DocumentStatus::POSTED;
            if ($isPosted) {
                $this->restorePostedLines(
                    $locked,
                    $actor,
                    now(),
                    "Koreksi edit catatan: {$locked->issue_number}"
                );
            }

            $locked->forceFill([
                'issue_date' => $issueDate->toDateString(),
                'issue_type' => $issueType->value,
                'recipient_unit' => $this->nullableTrim($data['recipient_unit'] ?? null),
                'reference_code' => $this->nullableTrim($data['reference_code'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ])->save();

            $locked->items()->delete();
            $locked->items()->createMany($preparedLines);

            if ($isPosted) {
                $this->applyPostedLines($locked, $actor, $this->resolveMovementAt($locked, now()));
            }

            $this->auditLogger->log(
                event: 'goods_issue.updated',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: array_merge(
                    $locked->only(['issue_date', 'issue_type', 'recipient_unit', 'reference_code', 'notes']),
                    ['lines_count' => count($preparedLines)]
                ),
                actor: $actor,
            );

            return $locked->load(['items.item.baseUnit', 'items.inputUnit', 'items.batch']);
        });
    }

    public function deleteDraft(GoodsIssue $issue, User $actor): void
    {
        DB::transaction(function () use ($issue, $actor): void {
            $locked = GoodsIssue::query()->whereKey($issue->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === DocumentStatus::POSTED) {
                $refills = FirstAidKitRefill::query()
                    ->where('goods_issue_id', $locked->id)
                    ->get();

                if ($refills->isNotEmpty()) {
                    $issueItems = $locked->items()->get();

                    foreach ($refills as $refill) {
                        $kit = FirstAidKit::query()
                            ->whereKey($refill->first_aid_kit_id)
                            ->lockForUpdate()
                            ->first();

                        if ($kit) {
                            $kitItems = $kit->items()->get()->keyBy('item_id');

                            foreach ($issueItems as $giLine) {
                                /** @var FirstAidKitItem|null $kitItem */
                                $kitItem = $kitItems->get($giLine->item_id);
                                if ($kitItem) {
                                    $newQty = bcsub(
                                        number_format((float) $kitItem->current_qty, 4, '.', ''),
                                        number_format((float) $giLine->base_qty, 4, '.', ''),
                                        4
                                    );
                                    if (bccomp($newQty, '0.0000', 4) < 0) {
                                        $newQty = '0.0000';
                                    }
                                    $kitItem->forceFill(['current_qty' => $newQty])->save();
                                }
                            }

                            $kit->load('items');
                            if ($kit->last_condition !== 'damaged') {
                                $needsRefill = $kit->items->contains(
                                    fn (FirstAidKitItem $line): bool => (float) $line->current_qty < (float) $line->standard_qty
                                );
                                $kit->forceFill([
                                    'last_condition' => $needsRefill ? 'needs_refill' : 'good',
                                ])->save();
                            }
                        }

                        $refill->delete();
                    }
                }

                $this->restorePostedLines(
                    $locked,
                    $actor,
                    now(),
                    "Hapus catatan: {$locked->issue_number}"
                );
            }

            $linkedVisits = PatientVisit::query()
                ->where('goods_issue_id', $locked->id)
                ->get();
            foreach ($linkedVisits as $visit) {
                $visit->items()->delete();
                $visit->forceFill(['goods_issue_id' => null])->save();
            }

            $oldValues = $locked->only(['issue_number', 'issue_type', 'status']);
            $locked->items()->delete();
            $locked->delete();

            $this->auditLogger->log(
                event: 'goods_issue.deleted',
                auditable: $locked,
                oldValues: $oldValues,
                actor: $actor,
            );
        });
    }

    public function post(GoodsIssue $issue, User $actor, ?string $idempotencyKey = null): GoodsIssue
    {
        return DB::transaction(function () use ($issue, $actor, $idempotencyKey): GoodsIssue {
            $locked = GoodsIssue::query()
                ->whereKey($issue->id)
                ->lockForUpdate()
                ->firstOrFail();

            $cleanKey = $this->nullableTrim($idempotencyKey);

            if (
                $locked->status === DocumentStatus::POSTED
                && $cleanKey !== null
                && $locked->idempotency_key === $cleanKey
            ) {
                return $locked->load(['items.item.baseUnit', 'items.inputUnit', 'items.batch']);
            }

            if ($locked->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => 'Dokumen barang keluar ini sudah diposting atau dibatalkan.',
                ]);
            }

            $this->assertIssueTypePermission($locked->issue_type, $actor);

            $postedAt = now();
            $movementAt = $this->resolveMovementAt($locked, $postedAt);
            $finalizedLinesCount = $this->applyPostedLines($locked, $actor, $movementAt);

            $locked->forceFill([
                'status' => DocumentStatus::POSTED->value,
                'posted_by' => $actor->id,
                'posted_at' => $postedAt,
                'idempotency_key' => $cleanKey,
            ])->save();

            $this->auditLogger->log(
                event: 'goods_issue.posted',
                auditable: $locked,
                oldValues: ['status' => DocumentStatus::DRAFT->value],
                newValues: [
                    'status' => DocumentStatus::POSTED->value,
                    'issue_number' => $locked->issue_number,
                    'issue_type' => $locked->issue_type->value,
                    'lines_count' => $finalizedLinesCount,
                ],
                actor: $actor,
            );

            return $locked->load(['items.item.baseUnit', 'items.inputUnit', 'items.batch']);
        });
    }

    public function reverse(GoodsIssue $issue, string $reason, User $actor): GoodsIssue
    {
        return DB::transaction(function () use ($issue, $reason, $actor): GoodsIssue {
            $locked = GoodsIssue::query()
                ->whereKey($issue->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== DocumentStatus::POSTED) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya dokumen berstatus terposting yang dapat dibatalkan (reversal).',
                ]);
            }

            $this->restorePostedLines($locked, $actor, now(), "Reversal: {$reason}");

            $locked->forceFill([
                'status' => DocumentStatus::REVERSED->value,
                'reversal_reason' => trim($reason),
            ])->save();

            $this->auditLogger->log(
                event: 'goods_issue.reversed',
                auditable: $locked,
                oldValues: ['status' => DocumentStatus::POSTED->value],
                newValues: [
                    'status' => DocumentStatus::REVERSED->value,
                    'issue_number' => $locked->issue_number,
                ],
                reason: trim($reason),
                actor: $actor,
            );

            return $locked->load(['items.item.baseUnit', 'items.inputUnit', 'items.batch']);
        });
    }

    private function applyPostedLines(GoodsIssue $locked, User $actor, CarbonInterface $postedAt): int
    {
        $lines = $locked->items()
            ->with(['item', 'inputUnit'])
            ->orderBy('item_id')
            ->orderBy('id')
            ->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu baris barang wajib diisi sebelum posting.',
            ]);
        }

        $movementType = $locked->issue_type === IssueType::RETURN_SUPPLIER
            ? MovementType::RETURN_OUT
            : MovementType::ISSUE;

        $finalizedLinesCount = 0;

        foreach ($lines as $line) {
            $item = $line->item;
            $baseQty = number_format((float) $line->base_qty, 4, '.', '');
            $conversionFactor = number_format((float) $line->conversion_factor, 4, '.', '');

            if ($item->track_batch) {
                $allocations = $this->fefoService->allocateLocked(
                    warehouseId: (int) $locked->warehouse_id,
                    item: $item,
                    requiredBaseQty: $baseQty,
                    explicitBatchId: $line->batch_id ? (int) $line->batch_id : null,
                    issueType: $locked->issue_type,
                );

                $isFirst = true;
                foreach ($allocations as $allocation) {
                    /** @var ItemBatch $batch */
                    $batch = $allocation['batch'];
                    $allocBaseQty = $allocation['qty'];
                    $allocInputQty = bccomp($conversionFactor, '0.0000', 4) > 0
                        ? bcdiv($allocBaseQty, $conversionFactor, 4)
                        : $allocBaseQty;

                    $newRemaining = bcsub(number_format((float) $batch->qty_remaining, 4, '.', ''), $allocBaseQty, 4);
                    $newStatus = bccomp($newRemaining, '0.0000', 4) === 0
                        ? BatchStatus::DEPLETED->value
                        : ($batch->isExpired() ? BatchStatus::EXPIRED->value : $batch->status->value);

                    $batch->forceFill([
                        'qty_remaining' => $newRemaining,
                        'status' => $newStatus,
                    ])->save();

                    $batchUnitCost = $batch->unit_cost !== null
                        ? number_format((float) $batch->unit_cost, 2, '.', '')
                        : null;

                    if ($isFirst) {
                        $line->forceFill([
                            'batch_id' => $batch->id,
                            'input_qty' => $allocInputQty,
                            'base_qty' => $allocBaseQty,
                            'unit_cost' => $batchUnitCost,
                        ])->save();
                        $isFirst = false;
                    } else {
                        GoodsIssueItem::query()->create([
                            'goods_issue_id' => $locked->id,
                            'item_id' => $item->id,
                            'batch_id' => $batch->id,
                            'input_unit_id' => $line->input_unit_id,
                            'input_qty' => $allocInputQty,
                            'conversion_factor' => $conversionFactor,
                            'base_qty' => $allocBaseQty,
                            'unit_cost' => $batchUnitCost,
                        ]);
                    }

                    $this->ledgerService->recordMovement(
                        warehouseId: (int) $locked->warehouse_id,
                        itemId: (int) $item->id,
                        batchId: (int) $batch->id,
                        movementType: $movementType,
                        referenceType: 'goods_issue',
                        referenceId: (int) $locked->id,
                        referenceNumber: $locked->issue_number,
                        qtyChange: bcmul($allocBaseQty, '-1', 4),
                        unitCost: $batchUnitCost,
                        notes: $locked->notes,
                        actor: $actor,
                        movedAt: $postedAt,
                    );

                    $finalizedLinesCount++;
                }
            } else {
                $this->ledgerService->recordMovement(
                    warehouseId: (int) $locked->warehouse_id,
                    itemId: (int) $item->id,
                    batchId: null,
                    movementType: $movementType,
                    referenceType: 'goods_issue',
                    referenceId: (int) $locked->id,
                    referenceNumber: $locked->issue_number,
                    qtyChange: bcmul($baseQty, '-1', 4),
                    unitCost: null,
                    notes: $locked->notes,
                    actor: $actor,
                    movedAt: $postedAt,
                );

                $finalizedLinesCount++;
            }
        }

        return $finalizedLinesCount;
    }

    private function restorePostedLines(GoodsIssue $locked, User $actor, CarbonInterface $at, string $note): void
    {
        $lines = $locked->items()
            ->with('item')
            ->orderBy('batch_id')
            ->orderBy('item_id')
            ->orderBy('id')
            ->get();

        $batchIds = $lines->pluck('batch_id')->filter()->unique()->sort()->values()->all();
        $lockedBatches = $batchIds !== []
            ? ItemBatch::query()
                ->whereIn('id', $batchIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
            : collect();

        foreach ($lines as $line) {
            $baseQty = number_format((float) $line->base_qty, 4, '.', '');
            $batchId = $line->batch_id ? (int) $line->batch_id : null;

            if ($batchId !== null) {
                /** @var ItemBatch|null $batch */
                $batch = $lockedBatches->get($batchId);
                if (! $batch) {
                    throw ValidationException::withMessages([
                        'stock' => "Batch tidak ditemukan untuk pemulihan {$line->item->name}.",
                    ]);
                }

                $newRemaining = bcadd(number_format((float) $batch->qty_remaining, 4, '.', ''), $baseQty, 4);
                $restoredStatus = $batch->isExpired() ? BatchStatus::EXPIRED->value : BatchStatus::ACTIVE->value;

                $batch->forceFill([
                    'qty_remaining' => $newRemaining,
                    'status' => $restoredStatus,
                ])->save();
            }

            $this->ledgerService->recordMovement(
                warehouseId: (int) $locked->warehouse_id,
                itemId: (int) $line->item_id,
                batchId: $batchId,
                movementType: MovementType::REVERSAL,
                referenceType: 'goods_issue',
                referenceId: (int) $locked->id,
                referenceNumber: $locked->issue_number,
                qtyChange: $baseQty,
                unitCost: $line->unit_cost !== null ? number_format((float) $line->unit_cost, 2, '.', '') : null,
                notes: $note,
                actor: $actor,
                movedAt: $at,
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array<int, array<string, mixed>>
     */
    private function prepareLines(array $rawLines): array
    {
        if ($rawLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu barang harus ditambahkan.',
            ]);
        }

        $prepared = [];

        foreach ($rawLines as $index => $line) {
            $item = Item::query()->find((int) ($line['item_id'] ?? 0));

            if (! $item || ! $item->is_active) {
                throw ValidationException::withMessages([
                    "items.{$index}.item_id" => 'Barang tidak ditemukan atau sudah nonaktif.',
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

            $converted = $this->unitConversionService->toBaseQty($item, $unit, $line['input_qty'] ?? 0);
            $batchId = $item->track_batch && isset($line['batch_id']) && $line['batch_id'] !== ''
                ? (int) $line['batch_id']
                : null;

            $prepared[] = [
                'item_id' => $item->id,
                'batch_id' => $batchId,
                'input_unit_id' => $unit->id,
                'input_qty' => number_format((float) $line['input_qty'], 4, '.', ''),
                'conversion_factor' => $converted['conversion_factor'],
                'base_qty' => $converted['base_qty'],
                'unit_cost' => null,
            ];
        }

        return $prepared;
    }

    private function assertIssueTypePermission(IssueType $issueType, User $actor): void
    {
        if ($issueType === IssueType::EXPIRED_DISPOSAL && ! $actor->can('goods_issues.dispose_expired')) {
            throw ValidationException::withMessages([
                'issue_type' => 'Anda tidak memiliki izin untuk melakukan pemusnahan barang kedaluwarsa.',
            ]);
        }
    }

    private function resolveMovementAt(GoodsIssue $issue, CarbonInterface $referenceTime): Carbon
    {
        if ($issue->issue_date) {
            return Carbon::parse($issue->issue_date->toDateString())
                ->setTime($referenceTime->hour, $referenceTime->minute, $referenceTime->second);
        }

        return Carbon::instance($referenceTime);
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
