<?php

namespace App\Services\Inventory;

use App\Enums\BatchStatus;
use App\Enums\IssueType;
use App\Models\Item;
use App\Models\ItemBatch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class FefoAllocationService
{
    /**
     * @return Collection<int, ItemBatch>
     */
    public function getAvailableBatches(int $warehouseId, int $itemId, bool $allowExpired = false): Collection
    {
        $query = ItemBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('item_id', $itemId)
            ->where('qty_remaining', '>', 0);

        if ($issueType === IssueType::EXPIRED_DISPOSAL) {
            $query->where(function ($q): void {
                $q->where('status', BatchStatus::EXPIRED->value)
                    ->orWhere(function ($sq): void {
                        $sq->whereNotNull('expiry_date')
                            ->whereDate('expiry_date', '<', today());
                    });
            });
        } elseif ($allowExpired) {
            $query->whereIn('status', [
                BatchStatus::ACTIVE->value,
                BatchStatus::EXPIRED->value,
                BatchStatus::QUARANTINED->value,
            ]);
        } else {
            $query->where('status', BatchStatus::ACTIVE->value)
                ->where(function ($q): void {
                    $q->whereNull('expiry_date')
                        ->orWhereDate('expiry_date', '>=', today());
                });
        }

        return $query
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expiry_date')
            ->orderBy('received_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Lock and allocate batches according to FEFO (or validate explicit batch choice).
     *
     * @return array<int, array{batch: ItemBatch, qty: string}>
     */
    public function allocateLocked(
        int $warehouseId,
        Item $item,
        string $requiredBaseQty,
        ?int $explicitBatchId,
        IssueType $issueType,
    ): array {
        $allowExpired = $issueType->allowsExpiredBatch();
        $required = number_format((float) $requiredBaseQty, 4, '.', '');

        if ($explicitBatchId !== null) {
            $batch = ItemBatch::query()
                ->where('id', $explicitBatchId)
                ->where('warehouse_id', $warehouseId)
                ->where('item_id', $item->id)
                ->lockForUpdate()
                ->first();

            if (! $batch) {
                throw ValidationException::withMessages([
                    'items' => "Batch tidak ditemukan untuk barang {$item->name}.",
                ]);
            }

            $isExpiredOrQuarantined = $batch->isExpired()
                || $batch->status === BatchStatus::EXPIRED
                || $batch->status === BatchStatus::QUARANTINED;

            if (! $allowExpired && $isExpiredOrQuarantined) {
                throw ValidationException::withMessages([
                    'items' => "Batch {$batch->batch_number} ({$item->name}) sudah kedaluwarsa atau dikarantina dan tidak boleh dikeluarkan untuk penggunaan normal.",
                ]);
            }

            $available = number_format((float) $batch->qty_remaining, 4, '.', '');
            if (bccomp($available, $required, 4) < 0) {
                throw ValidationException::withMessages([
                    'items' => "Stok batch {$batch->batch_number} ({$item->name}) tidak mencukupi (tersedia: {$available}, diminta: {$required}).",
                ]);
            }

            return [
                ['batch' => $batch, 'qty' => $required],
            ];
        }

        // Auto-FEFO allocation
        $query = ItemBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('item_id', $item->id)
            ->where('qty_remaining', '>', 0);

        if ($issueType === IssueType::EXPIRED_DISPOSAL) {
            $query->where(function ($q): void {
                $q->where('status', BatchStatus::EXPIRED->value)
                    ->orWhere(function ($sq): void {
                        $sq->whereNotNull('expiry_date')
                            ->whereDate('expiry_date', '<', today());
                    });
            });
        } elseif ($allowExpired) {
            $query->whereIn('status', [
                BatchStatus::ACTIVE->value,
                BatchStatus::EXPIRED->value,
                BatchStatus::QUARANTINED->value,
            ]);
        } else {
            $query->where('status', BatchStatus::ACTIVE->value)
                ->where(function ($q): void {
                    $q->whereNull('expiry_date')
                        ->orWhereDate('expiry_date', '>=', today());
                });
        }

        $batches = $query
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expiry_date')
            ->orderBy('received_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $required;
        $totalAvailable = '0.0000';
        $allocations = [];

        foreach ($batches as $batch) {
            $batchQty = number_format((float) $batch->qty_remaining, 4, '.', '');
            $totalAvailable = bcadd($totalAvailable, $batchQty, 4);

            if (bccomp($remaining, '0.0000', 4) <= 0) {
                continue;
            }

            $take = bccomp($batchQty, $remaining, 4) >= 0 ? $remaining : $batchQty;
            $allocations[] = [
                'batch' => $batch,
                'qty' => $take,
            ];
            $remaining = bcsub($remaining, $take, 4);
        }

        if (bccomp($remaining, '0.0000', 4) > 0) {
            throw ValidationException::withMessages([
                'items' => "Stok aktif {$item->name} tidak mencukupi (tersedia: {$totalAvailable}, diminta: {$required}).",
            ]);
        }

        return $allocations;
    }
}
