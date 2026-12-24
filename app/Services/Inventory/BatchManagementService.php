<?php

namespace App\Services\Inventory;

use App\Enums\BatchStatus;
use App\Models\ItemBatch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BatchManagementService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function quarantine(ItemBatch $batch, string $reason, User $actor): ItemBatch
    {
        return DB::transaction(function () use ($batch, $reason, $actor): ItemBatch {
            $locked = ItemBatch::query()
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            $qtyRemaining = number_format((float) $locked->qty_remaining, 4, '.', '');
            if (bccomp($qtyRemaining, '0.0000', 4) <= 0) {
                throw ValidationException::withMessages([
                    'batch' => 'Batch yang sudah habis tidak dapat dikarantina.',
                ]);
            }

            if ($locked->status === BatchStatus::QUARANTINED) {
                throw ValidationException::withMessages([
                    'batch' => 'Batch ini sudah berstatus karantina.',
                ]);
            }

            $oldStatus = $locked->status->value;

            $locked->forceFill([
                'status' => BatchStatus::QUARANTINED->value,
            ])->save();

            $this->auditLogger->log(
                event: 'batch.quarantined',
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => BatchStatus::QUARANTINED->value,
                    'batch_number' => $locked->batch_number,
                    'item_id' => $locked->item_id,
                ],
                reason: trim($reason),
                actor: $actor,
            );

            return $locked->fresh();
        });
    }

    public function release(ItemBatch $batch, string $reason, User $actor): ItemBatch
    {
        return DB::transaction(function () use ($batch, $reason, $actor): ItemBatch {
            $locked = ItemBatch::query()
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== BatchStatus::QUARANTINED) {
                throw ValidationException::withMessages([
                    'batch' => 'Hanya batch berstatus karantina yang dapat dilepas.',
                ]);
            }

            $qtyRemaining = number_format((float) $locked->qty_remaining, 4, '.', '');
            if (bccomp($qtyRemaining, '0.0000', 4) <= 0) {
                $restoredStatus = BatchStatus::DEPLETED;
            } elseif ($locked->isExpired()) {
                $restoredStatus = BatchStatus::EXPIRED;
            } else {
                $restoredStatus = BatchStatus::ACTIVE;
            }

            $locked->forceFill([
                'status' => $restoredStatus->value,
            ])->save();

            $this->auditLogger->log(
                event: 'batch.released',
                auditable: $locked,
                oldValues: ['status' => BatchStatus::QUARANTINED->value],
                newValues: [
                    'status' => $restoredStatus->value,
                    'batch_number' => $locked->batch_number,
                    'item_id' => $locked->item_id,
                ],
                reason: trim($reason),
                actor: $actor,
            );

            return $locked->fresh();
        });
    }
}
