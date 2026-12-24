<?php

namespace App\Console\Commands;

use App\Services\Inventory\StockReconciliationService;
use Illuminate\Console\Command;

class ReconcileStockCommand extends Command
{
    protected $signature = 'inventory:reconcile-stock';

    protected $description = 'Rekonsiliasi saldo stok dan qty batch terhadap ledger append-only stock_movements';

    public function handle(StockReconciliationService $service): int
    {
        $report = $service->reconcile();

        if ($report['discrepancies'] === []) {
            $this->info("Rekonsiliasi selesai: {$report['matched']} saldo cocok, 0 selisih.");

            return self::SUCCESS;
        }

        $this->error('Ditemukan '.count($report['discrepancies']).' ketidaksesuaian saldo stok!');
        $this->table(
            ['Tipe', 'Balance Key', 'Ledger Qty', 'Recorded Qty'],
            array_map(fn (array $d) => [
                $d['type'],
                $d['balance_key'],
                $d['ledger_qty'],
                $d['recorded_qty'],
            ], $report['discrepancies'])
        );

        return self::FAILURE;
    }
}
