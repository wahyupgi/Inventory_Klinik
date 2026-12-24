<?php

namespace App\Services\Inventory;

use App\Models\ItemBatch;
use App\Models\StockBalance;
use Illuminate\Support\Facades\DB;

class StockReconciliationService
{
    /**
     * Compare append-only stock_movements sums against stock_balances and item_batches.
     *
     * @return array{matched: int, discrepancies: array<int, array<string, mixed>>}
     */
    public function reconcile(): array
    {
        $ledgerTotals = DB::table('stock_movements')
            ->select([
                'warehouse_id',
                'item_id',
                'batch_id',
                DB::raw('SUM(qty_change) as ledger_qty'),
            ])
            ->groupBy('warehouse_id', 'item_id', 'batch_id')
            ->get();

        $balances = StockBalance::query()->get()->keyBy('balance_key');
        $batches = ItemBatch::query()->get()->keyBy('id');

        $seenBalanceKeys = [];
        $matched = 0;
        $discrepancies = [];

        foreach ($ledgerTotals as $row) {
            $batchId = $row->batch_id !== null ? (int) $row->batch_id : null;
            $key = StockBalance::makeKey((int) $row->warehouse_id, (int) $row->item_id, $batchId);
            $seenBalanceKeys[$key] = true;

            $ledgerQty = number_format((float) $row->ledger_qty, 4, '.', '');
            $balance = $balances->get($key);
            $balanceQty = $balance ? number_format((float) $balance->qty_on_hand, 4, '.', '') : '0.0000';

            if (bccomp($ledgerQty, $balanceQty, 4) !== 0) {
                $discrepancies[] = [
                    'type' => 'balance_mismatch',
                    'balance_key' => $key,
                    'warehouse_id' => (int) $row->warehouse_id,
                    'item_id' => (int) $row->item_id,
                    'batch_id' => $batchId,
                    'ledger_qty' => $ledgerQty,
                    'recorded_qty' => $balanceQty,
                ];
            } else {
                $matched++;
            }

            if ($batchId !== null) {
                $batch = $batches->get($batchId);
                $batchQty = $batch ? number_format((float) $batch->qty_remaining, 4, '.', '') : '0.0000';
                if (bccomp($ledgerQty, $batchQty, 4) !== 0) {
                    $discrepancies[] = [
                        'type' => 'batch_mismatch',
                        'balance_key' => $key,
                        'warehouse_id' => (int) $row->warehouse_id,
                        'item_id' => (int) $row->item_id,
                        'batch_id' => $batchId,
                        'ledger_qty' => $ledgerQty,
                        'recorded_qty' => $batchQty,
                    ];
                }
            }
        }

        // Check for orphaned non-zero balances with no movements
        foreach ($balances as $key => $balance) {
            if (isset($seenBalanceKeys[$key])) {
                continue;
            }
            $balanceQty = number_format((float) $balance->qty_on_hand, 4, '.', '');
            if (bccomp($balanceQty, '0.0000', 4) !== 0) {
                $discrepancies[] = [
                    'type' => 'orphan_balance',
                    'balance_key' => $key,
                    'warehouse_id' => (int) $balance->warehouse_id,
                    'item_id' => (int) $balance->item_id,
                    'batch_id' => $balance->batch_id ? (int) $balance->batch_id : null,
                    'ledger_qty' => '0.0000',
                    'recorded_qty' => $balanceQty,
                ];
            }
        }

        return [
            'matched' => $matched,
            'discrepancies' => $discrepancies,
        ];
    }
}
