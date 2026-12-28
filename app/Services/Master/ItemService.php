<?php

namespace App\Services\Master;

use App\Enums\ItemType;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitInspectionItem;
use App\Models\FirstAidKitItem;
use App\Models\GoodsIssueItem;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PatientVisitItem;
use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockOpnameItem;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ItemService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function generateNextSku(ItemType $type): string
    {
        $prefix = match ($type) {
            ItemType::MEDICINE => 'OBT',
            ItemType::BMHP => 'BMH',
            ItemType::EQUIPMENT => 'ALK',
            ItemType::CLINIC_SUPPLY => 'KLN',
        };

        $existingSkus = Item::query()
            ->where('sku', 'like', "{$prefix}-%")
            ->pluck('sku');

        $maxNumber = 0;
        foreach ($existingSkus as $sku) {
            if (preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/', $sku, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return sprintf('%s-%04d', $prefix, $maxNumber + 1);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Item
    {
        return DB::transaction(function () use ($data, $actor): Item {
            $item = Item::query()->create([
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => $this->nullableTrim($data['barcode'] ?? null),
                'name' => trim((string) $data['name']),
                'generic_name' => $this->nullableTrim($data['generic_name'] ?? null),
                'category_id' => $data['category_id'],
                'base_unit_id' => $data['base_unit_id'],
                'item_type' => $data['item_type'],
                'track_batch' => (bool) ($data['track_batch'] ?? false),
                'track_expiry' => (bool) ($data['track_expiry'] ?? false),
                'min_stock' => $data['min_stock'] ?? 0,
                'max_stock' => $data['max_stock'] ?? null,
                'storage_requirement' => $this->nullableTrim($data['storage_requirement'] ?? null),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncUnitConversions($item, $data['unit_conversions'] ?? []);

            $this->auditLogger->log(
                event: 'item.created',
                auditable: $item,
                newValues: $item->load('unitConversions')->toArray(),
                actor: $actor,
            );

            return $item->load(['category', 'baseUnit', 'unitConversions.fromUnit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Item $item, array $data, User $actor): Item
    {
        return DB::transaction(function () use ($item, $data, $actor): Item {
            $hasBatches = $item->batches()->exists();
            $hasHistory = $this->hasOperationalHistory($item);

            if ($hasHistory && (int) $data['base_unit_id'] !== (int) $item->base_unit_id) {
                throw ValidationException::withMessages([
                    'base_unit_id' => 'Satuan dasar tidak dapat diubah karena barang sudah memiliki riwayat stok/batch.',
                ]);
            }

            if ($hasBatches && ! (bool) ($data['track_batch'] ?? false)) {
                throw ValidationException::withMessages([
                    'track_batch' => 'Pelacakan batch tidak dapat dimatikan karena barang sudah memiliki data batch.',
                ]);
            }

            $oldValues = $item->load('unitConversions')->toArray();

            $item->fill([
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => $this->nullableTrim($data['barcode'] ?? null),
                'name' => trim((string) $data['name']),
                'generic_name' => $this->nullableTrim($data['generic_name'] ?? null),
                'category_id' => $data['category_id'],
                'base_unit_id' => $data['base_unit_id'],
                'item_type' => $data['item_type'],
                'track_batch' => (bool) ($data['track_batch'] ?? false),
                'track_expiry' => (bool) ($data['track_expiry'] ?? false),
                'min_stock' => $data['min_stock'] ?? 0,
                'max_stock' => $data['max_stock'] ?? null,
                'storage_requirement' => $this->nullableTrim($data['storage_requirement'] ?? null),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? $item->is_active),
            ])->save();

            $this->syncUnitConversions($item, $data['unit_conversions'] ?? []);

            $this->auditLogger->log(
                event: 'item.updated',
                auditable: $item,
                oldValues: $oldValues,
                newValues: $item->fresh()->load('unitConversions')->toArray(),
                actor: $actor,
            );

            return $item->load(['category', 'baseUnit', 'unitConversions.fromUnit']);
        });
    }

    public function toggleStatus(Item $item, User $actor): Item
    {
        $oldStatus = $item->is_active;
        $item->forceFill(['is_active' => ! $oldStatus])->save();

        $this->auditLogger->log(
            event: 'item.status_changed',
            auditable: $item,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $item->is_active],
            actor: $actor,
        );

        return $item;
    }

    public function delete(Item $item, User $actor): void
    {
        $isUsed = $this->hasOperationalHistory($item)
            || PurchaseRequestItem::query()->where('item_id', $item->id)->exists()
            || FirstAidKitItem::query()->where('item_id', $item->id)->exists()
            || FirstAidKitInspectionItem::query()->where('item_id', $item->id)->exists()
            || PatientVisitItem::query()->where('item_id', $item->id)->exists();

        if ($isUsed) {
            throw ValidationException::withMessages([
                'delete' => 'Barang sudah digunakan dalam data stok/transaksi. Nonaktifkan barang jika tidak lagi dipakai.',
            ]);
        }

        DB::transaction(function () use ($item, $actor): void {
            $oldValues = $item->toArray();
            $item->unitConversions()->delete();
            $item->delete();

            $this->auditLogger->log(
                event: 'item.deleted',
                auditable: $item,
                oldValues: $oldValues,
                actor: $actor,
            );
        });
    }

    public function forceDelete(Item $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            $oldValues = $item->toArray();
            $affectedKitIds = FirstAidKitItem::query()
                ->where('item_id', $item->id)
                ->pluck('first_aid_kit_id')
                ->unique()
                ->values()
                ->all();

            $deletedRelations = [
                'first_aid_kit_inspection_items' => FirstAidKitInspectionItem::query()->where('item_id', $item->id)->delete(),
                'first_aid_kit_items' => FirstAidKitItem::query()->where('item_id', $item->id)->delete(),
                'patient_visit_items' => PatientVisitItem::query()->where('item_id', $item->id)->delete(),
                'goods_issue_items' => GoodsIssueItem::query()->where('item_id', $item->id)->delete(),
                'goods_receipt_items' => GoodsReceiptItem::query()->where('item_id', $item->id)->delete(),
                'stock_opname_items' => StockOpnameItem::query()->where('item_id', $item->id)->delete(),
                'purchase_request_items' => PurchaseRequestItem::query()->where('item_id', $item->id)->delete(),
                'stock_movements' => StockMovement::query()->where('item_id', $item->id)->delete(),
                'stock_balances' => StockBalance::query()->where('item_id', $item->id)->delete(),
                'item_batches' => ItemBatch::query()->where('item_id', $item->id)->delete(),
                'unit_conversions' => $item->unitConversions()->delete(),
            ];

            $item->delete();

            if ($affectedKitIds !== []) {
                $affectedKits = FirstAidKit::query()
                    ->whereIn('id', $affectedKitIds)
                    ->where('last_condition', '!=', 'damaged')
                    ->with('items')
                    ->get();

                foreach ($affectedKits as $kit) {
                    $kit->forceFill([
                        'last_condition' => $kit->needsRefill() ? 'needs_refill' : 'good',
                    ])->save();
                }
            }

            $this->auditLogger->log(
                event: 'item.force_deleted',
                auditable: $item,
                oldValues: $oldValues,
                newValues: ['deleted_relations' => $deletedRelations],
                reason: 'force_delete',
                actor: $actor,
            );
        });
    }

    public function hasOperationalHistory(Item $item): bool
    {
        return $item->batches()->exists()
            || $item->stockBalances()->exists()
            || $item->stockMovements()->exists()
            || GoodsReceiptItem::query()->where('item_id', $item->id)->exists()
            || GoodsIssueItem::query()->where('item_id', $item->id)->exists()
            || StockOpnameItem::query()->where('item_id', $item->id)->exists();
    }

    /**
     * @param  array<int, array<string, mixed>>  $conversions
     */
    private function syncUnitConversions(Item $item, array $conversions): void
    {
        $item->unitConversions()->delete();

        foreach ($conversions as $conversion) {
            $fromUnitId = (int) ($conversion['from_unit_id'] ?? 0);
            $factor = $conversion['conversion_factor'] ?? null;

            if ($fromUnitId <= 0 || $fromUnitId === (int) $item->base_unit_id || $factor === null) {
                continue;
            }

            $item->unitConversions()->create([
                'from_unit_id' => $fromUnitId,
                'to_unit_id' => $item->base_unit_id,
                'conversion_factor' => $factor,
                'is_active' => true,
            ]);
        }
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
