<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Models\ItemBatch;
use App\Models\StorageLocation;
use App\Models\SystemSetting;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExpiryController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('expiry.view');

        $search = trim((string) $request->input('search', ''));
        $bucket = (string) $request->input('bucket', 'all_alerts');
        $status = (string) $request->input('status', 'all');
        $storageLocationId = $request->input('storage_location_id');
        $perPage = min(max((int) $request->input('per_page', 10), 5), 10);

        $settings = SystemSetting::allCached();
        $criticalDays = (int) ($settings['expiry_critical_days'] ?? 30);
        $warningDays = (int) ($settings['expiry_warning_days'] ?? 60);
        $noticeDays = (int) ($settings['expiry_notice_days'] ?? 90);

        $today = today();
        $todayStr = $today->toDateString();
        $criticalEndStr = $today->copy()->addDays($criticalDays)->toDateString();
        $warningEndStr = $today->copy()->addDays($warningDays)->toDateString();
        $noticeEndStr = $today->copy()->addDays($noticeDays)->toDateString();

        $warehouse = Warehouse::defaultActive();
        $warehouseId = $warehouse?->id ?? 0;

        $summaryRow = ItemBatch::query()
            ->join('items', 'items.id', '=', 'item_batches.item_id')
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->where('item_batches.warehouse_id', $warehouseId)
            ->where('item_batches.qty_remaining', '>', 0)
            ->whereNotNull('item_batches.expiry_date')
            ->selectRaw(
                "SUM(CASE WHEN DATE(item_batches.expiry_date) < ? OR item_batches.status = 'expired' THEN 1 ELSE 0 END) as expired_count, ".
                "SUM(CASE WHEN item_batches.status != 'expired' AND DATE(item_batches.expiry_date) >= ? AND DATE(item_batches.expiry_date) <= ? THEN 1 ELSE 0 END) as critical_count, ".
                "SUM(CASE WHEN item_batches.status != 'expired' AND DATE(item_batches.expiry_date) > ? AND DATE(item_batches.expiry_date) <= ? THEN 1 ELSE 0 END) as warning_count, ".
                "SUM(CASE WHEN item_batches.status != 'expired' AND DATE(item_batches.expiry_date) > ? AND DATE(item_batches.expiry_date) <= ? THEN 1 ELSE 0 END) as notice_count, ".
                "COALESCE(SUM(CASE WHEN (DATE(item_batches.expiry_date) <= ? OR item_batches.status = 'expired') AND item_batches.unit_cost IS NOT NULL THEN item_batches.qty_remaining * item_batches.unit_cost ELSE 0 END), 0) as total_value_at_risk",
                [$todayStr, $todayStr, $criticalEndStr, $criticalEndStr, $warningEndStr, $warningEndStr, $noticeEndStr, $noticeEndStr]
            )
            ->first();

        $summary = [
            'expired' => (int) ($summaryRow?->expired_count ?? 0),
            'critical' => (int) ($summaryRow?->critical_count ?? 0),
            'warning' => (int) ($summaryRow?->warning_count ?? 0),
            'notice' => (int) ($summaryRow?->notice_count ?? 0),
            'total_value_at_risk' => (float) ($summaryRow?->total_value_at_risk ?? 0),
        ];

        $query = ItemBatch::query()
            ->select('item_batches.*')
            ->join('items', 'items.id', '=', 'item_batches.item_id')
            ->where('items.item_type', '!=', ItemType::CLINIC_SUPPLY->value)
            ->where('item_batches.warehouse_id', $warehouseId)
            ->where('item_batches.qty_remaining', '>', 0)
            ->whereNotNull('item_batches.expiry_date')
            ->with([
                'item:id,sku,name,item_type,base_unit_id',
                'item.baseUnit:id,code',
                'storageLocation:id,code,name',
            ]);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(item_batches.batch_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(items.name) LIKE ?', [$pattern]);
            });
        }

        if ($storageLocationId !== null && $storageLocationId !== '' && is_numeric($storageLocationId)) {
            $query->where('item_batches.storage_location_id', (int) $storageLocationId);
        }

        if ($status !== 'all' && BatchStatus::tryFrom($status) !== null) {
            $query->where('item_batches.status', $status);
        }

        match ($bucket) {
            'all_alerts' => $query->where(function ($q) use ($noticeEndStr): void {
                $q->whereRaw('DATE(item_batches.expiry_date) <= ?', [$noticeEndStr])
                    ->orWhere('item_batches.status', BatchStatus::EXPIRED->value);
            }),
            'expired' => $query->where(function ($q) use ($todayStr): void {
                $q->whereRaw('DATE(item_batches.expiry_date) < ?', [$todayStr])
                    ->orWhere('item_batches.status', BatchStatus::EXPIRED->value);
            }),
            'critical' => $query->where('item_batches.status', '!=', BatchStatus::EXPIRED->value)
                ->whereRaw('DATE(item_batches.expiry_date) >= ?', [$todayStr])
                ->whereRaw('DATE(item_batches.expiry_date) <= ?', [$criticalEndStr]),
            'warning' => $query->where('item_batches.status', '!=', BatchStatus::EXPIRED->value)
                ->whereRaw('DATE(item_batches.expiry_date) > ?', [$criticalEndStr])
                ->whereRaw('DATE(item_batches.expiry_date) <= ?', [$warningEndStr]),
            'notice' => $query->where('item_batches.status', '!=', BatchStatus::EXPIRED->value)
                ->whereRaw('DATE(item_batches.expiry_date) > ?', [$warningEndStr])
                ->whereRaw('DATE(item_batches.expiry_date) <= ?', [$noticeEndStr]),
            'safe' => $query->where('item_batches.status', '!=', BatchStatus::EXPIRED->value)
                ->whereRaw('DATE(item_batches.expiry_date) > ?', [$noticeEndStr]),
            default => null,
        };

        $batches = $query
            ->orderBy('item_batches.expiry_date', 'asc')
            ->orderBy('item_batches.id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (ItemBatch $batch) use ($criticalDays, $warningDays, $noticeDays) {
                $daysUntilExpiry = $batch->expiry_date
                    ? (int) today()->diffInDays($batch->expiry_date, false)
                    : 0;

                if ($daysUntilExpiry < 0 || $batch->status === BatchStatus::EXPIRED) {
                    $alertLevel = 'expired';
                } elseif ($daysUntilExpiry <= $criticalDays) {
                    $alertLevel = 'critical';
                } elseif ($daysUntilExpiry <= $warningDays) {
                    $alertLevel = 'warning';
                } elseif ($daysUntilExpiry <= $noticeDays) {
                    $alertLevel = 'notice';
                } else {
                    $alertLevel = 'safe';
                }

                $qtyRemaining = (float) $batch->qty_remaining;
                $unitCost = $batch->unit_cost !== null ? (float) $batch->unit_cost : null;

                return [
                    'id' => $batch->id,
                    'item_id' => $batch->item_id,
                    'item_sku' => $batch->item?->sku,
                    'item_name' => $batch->item?->name,
                    'base_unit_code' => $batch->item?->baseUnit?->code,
                    'batch_number' => $batch->batch_number,
                    'storage_location_code' => $batch->storageLocation?->code,
                    'storage_location_name' => $batch->storageLocation?->name,
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'days_until_expiry' => $daysUntilExpiry,
                    'alert_level' => $alertLevel,
                    'qty_remaining' => $qtyRemaining,
                    'unit_cost' => $unitCost,
                    'value_at_risk' => $unitCost !== null ? round($qtyRemaining * $unitCost, 2) : null,
                    'status' => $batch->status->value,
                    'status_label' => $batch->status->label(),
                ];
            });

        $locations = $warehouseId > 0 ? StorageLocation::activeSummaryCached($warehouseId) : [];

        return Inertia::render('Inventory/Expiry/Index', [
            'batches' => $batches,
            'summary' => $summary,
            'thresholds' => [
                'critical_days' => $criticalDays,
                'warning_days' => $warningDays,
                'notice_days' => $noticeDays,
            ],
            'locations' => $locations,
            'filters' => [
                'search' => $search,
                'bucket' => $bucket,
                'status' => $status,
                'storage_location_id' => $storageLocationId ? (int) $storageLocationId : null,
                'per_page' => $perPage,
            ],
        ]);
    }
}
