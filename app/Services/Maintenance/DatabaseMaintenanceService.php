<?php

namespace App\Services\Maintenance;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class DatabaseMaintenanceService
{
    public const QUOTA_BYTES = 500 * 1024 * 1024; // 500 MB

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{
     *     driver: string,
     *     driver_label: string,
     *     total_bytes: int,
     *     quota_bytes: int,
     *     usage_percent: float,
     *     status: 'safe'|'warning'|'danger',
     *     last_cleaned_at: string|null,
     *     quick_clean: array{
     *         expired_sessions: int,
     *         expired_cache: int,
     *         old_export_jobs: int,
     *         total: int
     *     },
     *     tables: array<int, array{
     *         key: string,
     *         table: string,
     *         label: string,
     *         category: 'history'|'system'|'master',
     *         row_count: int,
     *         size_bytes: int|null,
     *         cleanable: bool
     *     }>
     * }
     */
    public function getStorageOverview(): array
    {
        $driver = DB::connection()->getDriverName();
        $driverLabel = match ($driver) {
            'pgsql' => 'PostgreSQL',
            'mysql', 'mariadb' => 'MySQL / MariaDB',
            'sqlite' => 'SQLite',
            default => strtoupper($driver),
        };

        $totalBytes = $this->resolveDatabaseSizeBytes($driver);
        $tableSizes = $this->resolveTableSizesMap($driver);

        $tableSpecs = [
            // History (cleanable)
            ['key' => 'patient_visits', 'table' => 'patient_visits', 'label' => 'Kunjungan Pasien', 'category' => 'history', 'cleanable' => true],
            ['key' => 'goods_receipts', 'table' => 'goods_receipts', 'label' => 'Riwayat Ambil Stok', 'category' => 'history', 'cleanable' => true],
            ['key' => 'goods_issues', 'table' => 'goods_issues', 'label' => 'Riwayat Pemakaian Klinik', 'category' => 'history', 'cleanable' => true],
            ['key' => 'stock_movements', 'table' => 'stock_movements', 'label' => 'Riwayat Mutasi Stok', 'category' => 'history', 'cleanable' => true],
            ['key' => 'first_aid_kit_inspections', 'table' => 'first_aid_kit_inspections', 'label' => 'Riwayat Cek P3K', 'category' => 'history', 'cleanable' => true],
            ['key' => 'first_aid_kit_refills', 'table' => 'first_aid_kit_refills', 'label' => 'Riwayat Isi Ulang P3K', 'category' => 'history', 'cleanable' => true],
            ['key' => 'depleted_batches', 'table' => 'item_batches', 'label' => 'Batch Stok Habis (0)', 'category' => 'history', 'cleanable' => true],
            // System (cleanable)
            ['key' => 'audit_logs', 'table' => 'audit_logs', 'label' => 'Log Aktivitas (Audit)', 'category' => 'system', 'cleanable' => true],
            ['key' => 'export_jobs', 'table' => 'export_jobs', 'label' => 'Riwayat Ekspor', 'category' => 'system', 'cleanable' => true],
            ['key' => 'sessions', 'table' => 'sessions', 'label' => 'Sesi Login', 'category' => 'system', 'cleanable' => true],
            ['key' => 'cache', 'table' => 'cache', 'label' => 'Cache Database', 'category' => 'system', 'cleanable' => true],
            // Master / Protected
            ['key' => 'items', 'table' => 'items', 'label' => 'Master Barang', 'category' => 'master', 'cleanable' => false],
            ['key' => 'stock_balances', 'table' => 'stock_balances', 'label' => 'Saldo Stok Aktif', 'category' => 'master', 'cleanable' => false],
            ['key' => 'first_aid_kits', 'table' => 'first_aid_kits', 'label' => 'Daftar Kotak P3K', 'category' => 'master', 'cleanable' => false],
        ];

        $tables = [];
        foreach ($tableSpecs as $spec) {
            if (! Schema::hasTable($spec['table'])) {
                continue;
            }

            $rowCount = $spec['key'] === 'depleted_batches'
                ? DB::table('item_batches')->where('qty_remaining', '<=', 0)->count()
                : DB::table($spec['table'])->count();

            $sizeBytes = $spec['key'] === 'depleted_batches'
                ? null
                : ($tableSizes[$spec['table']] ?? null);

            $tables[] = [
                'key' => $spec['key'],
                'table' => $spec['table'],
                'label' => $spec['label'],
                'category' => $spec['category'],
                'row_count' => $rowCount,
                'size_bytes' => $sizeBytes,
                'cleanable' => $spec['cleanable'],
            ];
        }

        $expiredSessions = $this->countExpiredSessions();
        $expiredCache = $this->countExpiredCache();
        $oldExportJobs = Schema::hasTable('export_jobs')
            ? DB::table('export_jobs')->where('created_at', '<', now()->subDays(7))->count()
            : 0;

        $usagePercent = round(min(100, ($totalBytes / self::QUOTA_BYTES) * 100), 1);
        $status = $usagePercent >= 85 ? 'danger' : ($usagePercent >= 70 ? 'warning' : 'safe');

        $lastCleanedAt = SystemSetting::getValue('last_maintenance_cleaned_at');

        return [
            'driver' => $driver,
            'driver_label' => $driverLabel,
            'total_bytes' => $totalBytes,
            'quota_bytes' => self::QUOTA_BYTES,
            'usage_percent' => $usagePercent,
            'status' => $status,
            'last_cleaned_at' => is_string($lastCleanedAt) && $lastCleanedAt !== '' ? $lastCleanedAt : null,
            'quick_clean' => [
                'expired_sessions' => $expiredSessions,
                'expired_cache' => $expiredCache,
                'old_export_jobs' => $oldExportJobs,
                'total' => $expiredSessions + $expiredCache + $oldExportJobs,
            ],
            'tables' => $tables,
        ];
    }

    /**
     * @return array{
     *     cutoff_date: string,
     *     include_transactions: bool,
     *     include_logs: bool,
     *     counts: array{
     *         patient_visits: int,
     *         goods_receipts: int,
     *         goods_issues: int,
     *         first_aid_kit_inspections: int,
     *         first_aid_kit_refills: int,
     *         stock_movements: int,
     *         depleted_batches: int,
     *         audit_logs: int,
     *         export_jobs: int
     *     },
     *     total_rows: int
     * }
     */
    public function previewPurge(string $cutoffDate, bool $includeTransactions, bool $includeLogs): array
    {
        $parsedDate = Carbon::parse($cutoffDate)->toDateString();
        $cutoffEnd = Carbon::parse($cutoffDate)->endOfDay();

        $counts = [
            'patient_visits' => 0,
            'goods_receipts' => 0,
            'goods_issues' => 0,
            'first_aid_kit_inspections' => 0,
            'first_aid_kit_refills' => 0,
            'stock_movements' => 0,
            'depleted_batches' => 0,
            'audit_logs' => 0,
            'export_jobs' => 0,
        ];

        if ($includeTransactions) {
            if (Schema::hasTable('patient_visits')) {
                $counts['patient_visits'] = DB::table('patient_visits')
                    ->whereDate('visit_date', '<=', $parsedDate)
                    ->count();
            }

            $issueIds = Schema::hasTable('goods_issues')
                ? DB::table('goods_issues')->whereDate('issue_date', '<=', $parsedDate)->pluck('id')->all()
                : [];
            $counts['goods_issues'] = count($issueIds);

            $receiptIds = Schema::hasTable('goods_receipts')
                ? DB::table('goods_receipts')->whereDate('receipt_date', '<=', $parsedDate)->pluck('id')->all()
                : [];
            $counts['goods_receipts'] = count($receiptIds);

            if (Schema::hasTable('first_aid_kit_inspections')) {
                $counts['first_aid_kit_inspections'] = DB::table('first_aid_kit_inspections')
                    ->whereDate('inspected_at', '<=', $parsedDate)
                    ->count();
            }

            if (Schema::hasTable('first_aid_kit_refills')) {
                $refillQuery = DB::table('first_aid_kit_refills')
                    ->where(function ($query) use ($parsedDate, $issueIds): void {
                        $query->whereDate('refilled_at', '<=', $parsedDate);
                        if ($issueIds !== []) {
                            $query->orWhereIn('goods_issue_id', $issueIds);
                        }
                    });
                $counts['first_aid_kit_refills'] = $refillQuery->count();
            }

            if (Schema::hasTable('stock_movements')) {
                $counts['stock_movements'] = DB::table('stock_movements')
                    ->where('moved_at', '<=', $cutoffEnd)
                    ->count();
            }

            $counts['depleted_batches'] = count($this->findDeletableDepletedBatchIds($cutoffEnd, $receiptIds, $issueIds));
        }

        if ($includeLogs) {
            if (Schema::hasTable('audit_logs')) {
                $counts['audit_logs'] = DB::table('audit_logs')
                    ->where('created_at', '<=', $cutoffEnd)
                    ->count();
            }

            if (Schema::hasTable('export_jobs')) {
                $counts['export_jobs'] = DB::table('export_jobs')
                    ->where('created_at', '<=', $cutoffEnd)
                    ->count();
            }
        }

        return [
            'cutoff_date' => $parsedDate,
            'include_transactions' => $includeTransactions,
            'include_logs' => $includeLogs,
            'counts' => $counts,
            'total_rows' => array_sum($counts),
        ];
    }

    /**
     * @return array{
     *     expired_sessions: int,
     *     expired_cache: int,
     *     expired_cache_locks: int,
     *     old_export_jobs: int,
     *     total_deleted: int
     * }
     */
    public function cleanupSystem(User $actor): array
    {
        $exportFilesToDelete = [];

        $result = DB::transaction(function () use ($actor, &$exportFilesToDelete): array {
            $deletedSessions = $this->deleteExpiredSessions();
            $deletedCache = $this->deleteExpiredCache();
            $deletedCacheLocks = $this->deleteExpiredCacheLocks();

            $deletedExportJobs = 0;
            if (Schema::hasTable('export_jobs')) {
                $oldJobsQuery = DB::table('export_jobs')->where('created_at', '<', now()->subDays(7));
                $exportFilesToDelete = (clone $oldJobsQuery)
                    ->whereNotNull('file_path')
                    ->pluck('file_path')
                    ->filter(fn ($path) => is_string($path) && $path !== '')
                    ->values()
                    ->all();
                $deletedExportJobs = $oldJobsQuery->delete();
            }

            $totalDeleted = $deletedSessions + $deletedCache + $deletedCacheLocks + $deletedExportJobs;

            $this->touchLastCleanedAt();

            $summary = [
                'expired_sessions' => $deletedSessions,
                'expired_cache' => $deletedCache,
                'expired_cache_locks' => $deletedCacheLocks,
                'old_export_jobs' => $deletedExportJobs,
                'total_deleted' => $totalDeleted,
            ];

            $this->auditLogger->log(
                event: 'maintenance.system_cleaned',
                newValues: $summary,
                actor: $actor,
            );

            return $summary;
        });

        $this->deleteLocalFiles($exportFilesToDelete);

        return $result;
    }

    /**
     * @return array{
     *     cutoff_date: string,
     *     deleted: array<string, int>,
     *     total_deleted: int
     * }
     */
    public function purgeHistory(string $cutoffDate, bool $includeTransactions, bool $includeLogs, User $actor): array
    {
        $parsedDate = Carbon::parse($cutoffDate)->toDateString();
        $cutoffEnd = Carbon::parse($cutoffDate)->endOfDay();
        $filesToDelete = [];

        $result = DB::transaction(function () use ($parsedDate, $cutoffEnd, $includeTransactions, $includeLogs, $actor, &$filesToDelete): array {
            $deleted = [
                'patient_visits' => 0,
                'goods_receipts' => 0,
                'goods_issues' => 0,
                'first_aid_kit_inspections' => 0,
                'first_aid_kit_refills' => 0,
                'stock_movements' => 0,
                'stock_opnames' => 0,
                'purchase_requests' => 0,
                'depleted_batches' => 0,
                'audit_logs' => 0,
                'export_jobs' => 0,
                'expired_sessions' => 0,
                'expired_cache' => 0,
            ];

            if ($includeTransactions) {
                // 1. Patient visits (patient_visit_items cascades)
                if (Schema::hasTable('patient_visits')) {
                    $deleted['patient_visits'] = DB::table('patient_visits')
                        ->whereDate('visit_date', '<=', $parsedDate)
                        ->delete();
                }

                // 2. Collect goods_issues IDs up to cutoff
                $issueIds = Schema::hasTable('goods_issues')
                    ? DB::table('goods_issues')->whereDate('issue_date', '<=', $parsedDate)->pluck('id')->all()
                    : [];

                // 3. Delete first_aid_kit_refills BEFORE goods_issues (restrictOnDelete FK)
                if (Schema::hasTable('first_aid_kit_refills')) {
                    $deleted['first_aid_kit_refills'] = DB::table('first_aid_kit_refills')
                        ->where(function ($query) use ($parsedDate, $issueIds): void {
                            $query->whereDate('refilled_at', '<=', $parsedDate);
                            if ($issueIds !== []) {
                                $query->orWhereIn('goods_issue_id', $issueIds);
                            }
                        })
                        ->delete();
                }

                // 4. Delete first_aid_kit_inspections (inspection_items cascades)
                if (Schema::hasTable('first_aid_kit_inspections')) {
                    $deleted['first_aid_kit_inspections'] = DB::table('first_aid_kit_inspections')
                        ->whereDate('inspected_at', '<=', $parsedDate)
                        ->delete();
                }

                // 5. Clear self-FK & delete goods_issues (goods_issue_items cascades)
                if ($issueIds !== [] && Schema::hasTable('goods_issues')) {
                    foreach (array_chunk($issueIds, 500) as $chunk) {
                        DB::table('goods_issues')
                            ->whereIn('reversed_from_id', $chunk)
                            ->update(['reversed_from_id' => null]);
                    }

                    foreach (array_chunk($issueIds, 500) as $chunk) {
                        $deleted['goods_issues'] += DB::table('goods_issues')
                            ->whereIn('id', $chunk)
                            ->delete();
                    }
                }

                // 6. Collect goods_receipts IDs & attachment paths, clear self-FK & delete (goods_receipt_items cascades)
                if (Schema::hasTable('goods_receipts')) {
                    $receipts = DB::table('goods_receipts')
                        ->whereDate('receipt_date', '<=', $parsedDate)
                        ->get(['id', 'attachment_path']);

                    $receiptIds = $receipts->pluck('id')->all();
                    foreach ($receipts as $receipt) {
                        if (is_string($receipt->attachment_path) && $receipt->attachment_path !== '') {
                            $filesToDelete[] = $receipt->attachment_path;
                        }
                    }

                    if ($receiptIds !== []) {
                        foreach (array_chunk($receiptIds, 500) as $chunk) {
                            DB::table('goods_receipts')
                                ->whereIn('reversed_from_id', $chunk)
                                ->update(['reversed_from_id' => null]);
                        }

                        foreach (array_chunk($receiptIds, 500) as $chunk) {
                            $deleted['goods_receipts'] += DB::table('goods_receipts')
                                ->whereIn('id', $chunk)
                                ->delete();
                        }
                    }
                }

                // 7. Delete stock_movements up to cutoffEnd
                if (Schema::hasTable('stock_movements')) {
                    $deleted['stock_movements'] = DB::table('stock_movements')
                        ->where('moved_at', '<=', $cutoffEnd)
                        ->delete();
                }

                // 8. Delete non-draft stock_opnames & purchase_requests up to cutoff
                if (Schema::hasTable('stock_opnames')) {
                    $deleted['stock_opnames'] = DB::table('stock_opnames')
                        ->where('status', '!=', 'draft')
                        ->where('cutoff_at', '<=', $cutoffEnd)
                        ->delete();
                }

                if (Schema::hasTable('purchase_requests')) {
                    $deleted['purchase_requests'] = DB::table('purchase_requests')
                        ->whereDate('request_date', '<=', $parsedDate)
                        ->delete();
                }

                // 9. Clean unreferenced depleted item_batches & their zero stock_balances
                $batchIds = $this->findDeletableDepletedBatchIds($cutoffEnd, [], []);
                if ($batchIds !== []) {
                    foreach (array_chunk($batchIds, 500) as $chunk) {
                        if (Schema::hasTable('stock_balances')) {
                            DB::table('stock_balances')
                                ->whereIn('batch_id', $chunk)
                                ->where('qty_on_hand', '<=', 0)
                                ->delete();
                        }

                        $deleted['depleted_batches'] += DB::table('item_batches')
                            ->whereIn('id', $chunk)
                            ->delete();
                    }
                }
            }

            if ($includeLogs) {
                // 10. Delete audit_logs up to cutoffEnd
                if (Schema::hasTable('audit_logs')) {
                    $deleted['audit_logs'] = DB::table('audit_logs')
                        ->where('created_at', '<=', $cutoffEnd)
                        ->delete();
                }

                // 11. Delete export_jobs up to cutoffEnd
                if (Schema::hasTable('export_jobs')) {
                    $oldJobsQuery = DB::table('export_jobs')->where('created_at', '<=', $cutoffEnd);
                    $jobPaths = (clone $oldJobsQuery)
                        ->whereNotNull('file_path')
                        ->pluck('file_path')
                        ->filter(fn ($path) => is_string($path) && $path !== '')
                        ->values()
                        ->all();
                    $filesToDelete = array_merge($filesToDelete, $jobPaths);
                    $deleted['export_jobs'] = $oldJobsQuery->delete();
                }
            }

            // Always clean expired sessions & cache
            $deleted['expired_sessions'] = $this->deleteExpiredSessions();
            $deleted['expired_cache'] = $this->deleteExpiredCache() + $this->deleteExpiredCacheLocks();

            $this->touchLastCleanedAt();

            $totalDeleted = array_sum($deleted);

            $this->auditLogger->log(
                event: 'maintenance.history_purged',
                newValues: [
                    'cutoff_date' => $parsedDate,
                    'include_transactions' => $includeTransactions,
                    'include_logs' => $includeLogs,
                    'deleted' => $deleted,
                    'total_deleted' => $totalDeleted,
                ],
                actor: $actor,
            );

            return [
                'cutoff_date' => $parsedDate,
                'deleted' => $deleted,
                'total_deleted' => $totalDeleted,
            ];
        });

        DB::afterCommit(function () use ($filesToDelete): void {
            $this->deleteLocalFiles($filesToDelete);
        });

        return $result;
    }

    /**
     * Find depleted item_batches (qty_remaining <= 0) safe to delete without violating FKs
     * or touching any batch that still has stock or active references.
     *
     * @param  array<int, int|string>  $excludingReceiptIds
     * @param  array<int, int|string>  $excludingIssueIds
     * @return array<int, int>
     */
    private function findDeletableDepletedBatchIds(
        Carbon $cutoffEnd,
        array $excludingReceiptIds,
        array $excludingIssueIds
    ): array {
        if (! Schema::hasTable('item_batches')) {
            return [];
        }

        $query = DB::table('item_batches')
            ->where('qty_remaining', '<=', 0)
            ->where(function ($q) use ($cutoffEnd): void {
                $q->where('updated_at', '<=', $cutoffEnd)
                    ->orWhereNull('updated_at');
            });

        if (Schema::hasTable('stock_balances')) {
            $query->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('stock_balances')
                    ->whereColumn('stock_balances.batch_id', 'item_batches.id')
                    ->where('stock_balances.qty_on_hand', '>', 0);
            });
        }

        if (Schema::hasTable('goods_receipt_items')) {
            $query->whereNotExists(function ($sub) use ($excludingReceiptIds): void {
                $sub->selectRaw('1')
                    ->from('goods_receipt_items')
                    ->whereColumn('goods_receipt_items.batch_id', 'item_batches.id');
                if ($excludingReceiptIds !== []) {
                    $sub->whereNotIn('goods_receipt_items.goods_receipt_id', $excludingReceiptIds);
                }
            });
        }

        if (Schema::hasTable('goods_issue_items')) {
            $query->whereNotExists(function ($sub) use ($excludingIssueIds): void {
                $sub->selectRaw('1')
                    ->from('goods_issue_items')
                    ->whereColumn('goods_issue_items.batch_id', 'item_batches.id');
                if ($excludingIssueIds !== []) {
                    $sub->whereNotIn('goods_issue_items.goods_issue_id', $excludingIssueIds);
                }
            });
        }

        if (Schema::hasTable('stock_movements')) {
            $isPreviewMode = $excludingReceiptIds !== [] || $excludingIssueIds !== [];
            $query->whereNotExists(function ($sub) use ($cutoffEnd, $isPreviewMode): void {
                $sub->selectRaw('1')
                    ->from('stock_movements')
                    ->whereColumn('stock_movements.batch_id', 'item_batches.id');
                if ($isPreviewMode) {
                    $sub->where('stock_movements.moved_at', '>', $cutoffEnd);
                }
            });
        }

        if (Schema::hasTable('stock_opname_items')) {
            $isPreviewMode = $excludingReceiptIds !== [] || $excludingIssueIds !== [];
            $query->whereNotExists(function ($sub) use ($cutoffEnd, $isPreviewMode): void {
                $sub->selectRaw('1')
                    ->from('stock_opname_items')
                    ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_items.stock_opname_id')
                    ->whereColumn('stock_opname_items.batch_id', 'item_batches.id');
                if ($isPreviewMode) {
                    $sub->where(function ($w) use ($cutoffEnd): void {
                        $w->where('stock_opnames.status', 'draft')
                            ->orWhere('stock_opnames.cutoff_at', '>', $cutoffEnd);
                    });
                }
            });
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function resolveDatabaseSizeBytes(string $driver): int
    {
        try {
            if ($driver === 'pgsql') {
                $row = DB::selectOne('SELECT pg_database_size(current_database()) AS size_bytes');

                return (int) ($row->size_bytes ?? 0);
            }

            if ($driver === 'sqlite') {
                $pageCount = DB::selectOne('PRAGMA page_count');
                $pageSize = DB::selectOne('PRAGMA page_size');
                $count = (int) ($pageCount->page_count ?? 0);
                $size = (int) ($pageSize->page_size ?? 0);

                return $count * $size;
            }

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $row = DB::selectOne(
                    'SELECT COALESCE(SUM(data_length + index_length), 0) AS size_bytes FROM information_schema.TABLES WHERE table_schema = DATABASE()'
                );

                return (int) ($row->size_bytes ?? 0);
            }
        } catch (\Throwable) {
            return 0;
        }

        return 0;
    }

    /**
     * @return array<string, int>
     */
    private function resolveTableSizesMap(string $driver): array
    {
        $map = [];

        try {
            if ($driver === 'pgsql') {
                $rows = DB::select("
                    SELECT c.relname AS table_name, pg_total_relation_size(c.oid) AS size_bytes
                    FROM pg_class c
                    JOIN pg_namespace n ON n.oid = c.relnamespace
                    WHERE n.nspname = 'public' AND c.relkind = 'r'
                ");

                foreach ($rows as $row) {
                    $map[(string) $row->table_name] = (int) $row->size_bytes;
                }
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $rows = DB::select('
                    SELECT table_name AS table_name, COALESCE(data_length + index_length, 0) AS size_bytes
                    FROM information_schema.TABLES
                    WHERE table_schema = DATABASE()
                ');

                foreach ($rows as $row) {
                    $map[(string) $row->table_name] = (int) $row->size_bytes;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $map;
    }

    private function countExpiredSessions(): int
    {
        if (! Schema::hasTable('sessions')) {
            return 0;
        }

        $cutoff = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        return DB::table('sessions')->where('last_activity', '<', $cutoff)->count();
    }

    private function deleteExpiredSessions(): int
    {
        if (! Schema::hasTable('sessions')) {
            return 0;
        }

        $cutoff = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        return DB::table('sessions')->where('last_activity', '<', $cutoff)->delete();
    }

    private function countExpiredCache(): int
    {
        $count = 0;
        $nowTs = now()->timestamp;

        if (Schema::hasTable('cache')) {
            $count += DB::table('cache')->where('expiration', '<', $nowTs)->count();
        }

        if (Schema::hasTable('cache_locks')) {
            $count += DB::table('cache_locks')->where('expiration', '<', $nowTs)->count();
        }

        return $count;
    }

    private function deleteExpiredCache(): int
    {
        if (! Schema::hasTable('cache')) {
            return 0;
        }

        return DB::table('cache')->where('expiration', '<', now()->timestamp)->delete();
    }

    private function deleteExpiredCacheLocks(): int
    {
        if (! Schema::hasTable('cache_locks')) {
            return 0;
        }

        return DB::table('cache_locks')->where('expiration', '<', now()->timestamp)->delete();
    }

    private function touchLastCleanedAt(): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => 'last_maintenance_cleaned_at'],
            [
                'group' => 'maintenance',
                'value' => now()->toIso8601String(),
                'type' => 'string',
                'description' => 'Waktu terakhir pembersihan database dilakukan.',
            ]
        );
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteLocalFiles(array $paths): void
    {
        $disk = Storage::disk('local');
        foreach (array_unique($paths) as $path) {
            try {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            } catch (\Throwable) {
                // Ignore missing/unremovable local files so DB cleanup stays successful
            }
        }
    }
}
