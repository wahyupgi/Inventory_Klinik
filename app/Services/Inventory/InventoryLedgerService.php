<?php

namespace App\Services\Inventory;

use App\Enums\MovementType;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryLedgerService
{
    /**
     * Authoritative single gateway for updating stock_balances and appending
     * immutable stock_movements ledger entries. Must run inside a DB transaction.
     */
    public function recordMovement(
        int $warehouseId,
        int $itemId,
        ?int $batchId,
        MovementType $movementType,
        string $referenceType,
        int $referenceId,
        string $referenceNumber,
        string $qtyChange,
        ?string $unitCost,
        ?string $notes,
        User $actor,
        ?CarbonInterface $movedAt = null,
    ): StockMovement {
        if (bccomp($qtyChange, '0.0000', 4) === 0) {
            throw new LogicException('Stock movement qty_change cannot be zero.');
        }

        $balanceKey = StockBalance::makeKey($warehouseId, $itemId, $batchId);

        $balance = StockBalance::query()
            ->where('balance_key', $balanceKey)
            ->lockForUpdate()
            ->first();

        if (! $balance) {
            StockBalance::query()->insertOrIgnore([
                'warehouse_id' => $warehouseId,
                'item_id' => $itemId,
                'batch_id' => $batchId,
                'balance_key' => $balanceKey,
                'qty_on_hand' => '0.0000',
                'avg_unit_cost' => null,
                'last_movement_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $balance = StockBalance::query()
                ->where('balance_key', $balanceKey)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $qtyBefore = number_format((float) $balance->qty_on_hand, 4, '.', '');
        $normalizedChange = number_format((float) $qtyChange, 4, '.', '');
        $qtyAfter = bcadd($qtyBefore, $normalizedChange, 4);

        if (bccomp($qtyAfter, '0.0000', 4) < 0) {
            throw ValidationException::withMessages([
                'stock' => "Stok tidak mencukupi (tersedia: {$qtyBefore}, perubahan: {$normalizedChange}).",
            ]);
        }

        $avgUnitCost = $balance->avg_unit_cost !== null
            ? number_format((float) $balance->avg_unit_cost, 2, '.', '')
            : null;

        if (bccomp($normalizedChange, '0.0000', 4) > 0 && $unitCost !== null && is_numeric($unitCost)) {
            $incomingCost = number_format((float) $unitCost, 2, '.', '');
            if ($avgUnitCost === null || bccomp($qtyBefore, '0.0000', 4) <= 0) {
                $avgUnitCost = $incomingCost;
            } else {
                $existingValue = bcmul($qtyBefore, $avgUnitCost, 6);
                $incomingValue = bcmul($normalizedChange, $incomingCost, 6);
                $totalValue = bcadd($existingValue, $incomingValue, 6);
                $avgUnitCost = bcdiv($totalValue, $qtyAfter, 2);
            }
        }

        $effectiveMovedAt = $movedAt ?? now();

        $balance->forceFill([
            'qty_on_hand' => $qtyAfter,
            'avg_unit_cost' => $avgUnitCost,
            'last_movement_at' => $effectiveMovedAt,
        ])->save();

        return StockMovement::query()->create([
            'warehouse_id' => $warehouseId,
            'item_id' => $itemId,
            'batch_id' => $batchId,
            'movement_type' => $movementType->value,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reference_number' => $referenceNumber,
            'qty_before' => $qtyBefore,
            'qty_change' => $normalizedChange,
            'qty_after' => $qtyAfter,
            'unit_cost' => $unitCost !== null && is_numeric($unitCost)
                ? number_format((float) $unitCost, 2, '.', '')
                : null,
            'notes' => $notes,
            'created_by' => $actor->id,
            'moved_at' => $effectiveMovedAt,
        ]);
    }

    /**
     * Synchronize the date portion of moved_at (preserving time-of-day) when a posted
     * document's transaction date is corrected without changing stock quantities.
     */
    public function syncMovementDate(
        string $referenceType,
        int $referenceId,
        MovementType $movementType,
        CarbonInterface $transactionDate,
    ): int {
        $targetDate = $transactionDate->toDateString();

        $rows = DB::table('stock_movements')
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('movement_type', $movementType->value)
            ->get(['id', 'moved_at']);

        $updated = 0;

        foreach ($rows as $row) {
            $current = $row->moved_at ? Carbon::parse((string) $row->moved_at) : now();
            if ($current->toDateString() === $targetDate) {
                continue;
            }

            $newMovedAt = Carbon::parse($targetDate)
                ->setTime($current->hour, $current->minute, $current->second);

            DB::table('stock_movements')
                ->where('id', $row->id)
                ->update(['moved_at' => $newMovedAt->format('Y-m-d H:i:s')]);

            $updated++;
        }

        return $updated;
    }
}
