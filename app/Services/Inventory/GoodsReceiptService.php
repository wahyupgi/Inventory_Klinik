<?php

namespace App\Services\Inventory;

use App\Enums\BatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\MovementType;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\DocumentNumberGenerator;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class GoodsReceiptService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly UnitConversionService $unitConversionService,
        private readonly InventoryLedgerService $ledgerService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, ?UploadedFile $attachment, User $actor): GoodsReceipt
    {
        return DB::transaction(function () use ($data, $attachment, $actor): GoodsReceipt {
            $warehouseId = (int) ($data['warehouse_id'] ?? Warehouse::defaultActive()?->id ?? 0);
            if ($warehouseId <= 0) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang aktif tidak ditemukan.',
                ]);
            }

            $receiptDate = Carbon::parse((string) $data['receipt_date']);
            $receiptNumber = $this->numberGenerator->next('prefix_goods_receipt', 'GR', $receiptDate);
            $preparedLines = $this->prepareLines($data['items'] ?? [], $receiptDate);

            $supplierId = isset($data['supplier_id']) && $data['supplier_id'] !== '' && $data['supplier_id'] !== null
                ? (int) $data['supplier_id']
                : null;
            $sourceName = $this->nullableTrim($data['source_name'] ?? null);
            if ($supplierId === null && $sourceName === null) {
                $sourceName = 'Gudang / Pengadaan';
            }

            $attachmentPath = $attachment
                ? $attachment->store('goods_receipts/'.$receiptDate->format('Ym'), 'local')
                : null;

            $receipt = GoodsReceipt::query()->create([
                'receipt_number' => $receiptNumber,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $supplierId,
                'source_name' => $sourceName,
                'receipt_date' => $receiptDate->toDateString(),
                'supplier_invoice_no' => $this->nullableTrim($data['supplier_invoice_no'] ?? null),
                'status' => DocumentStatus::DRAFT->value,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'attachment_path' => $attachmentPath,
                'created_by' => $actor->id,
            ]);

            $receipt->items()->createMany($preparedLines);

            $this->auditLogger->log(
                event: 'goods_receipt.created',
                auditable: $receipt,
                newValues: [
                    'receipt_number' => $receipt->receipt_number,
                    'supplier_id' => $receipt->supplier_id,
                    'source_name' => $receipt->source_name,
                    'receipt_date' => $receipt->receipt_date?->toDateString(),
                    'lines_count' => count($preparedLines),
                ],
                actor: $actor,
            );

            return $receipt->load(['supplier', 'items.item.baseUnit', 'items.inputUnit', 'items.storageLocation']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(GoodsReceipt $receipt, array $data, ?UploadedFile $attachment, User $actor): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $data, $attachment, $actor): GoodsReceipt {
            $locked = GoodsReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [DocumentStatus::DRAFT, DocumentStatus::POSTED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Catatan yang sudah dibatalkan tidak dapat diubah.',
                ]);
            }

            $oldValues = $locked->only(['supplier_id', 'source_name', 'receipt_date', 'supplier_invoice_no', 'notes']);
            $oldReceiptDate = $locked->receipt_date?->toDateString();
            $receiptDate = Carbon::parse((string) $data['receipt_date']);
            $preparedLines = $this->prepareLines($data['items'] ?? [], $receiptDate);

            $supplierId = array_key_exists('supplier_id', $data)
                ? (($data['supplier_id'] !== '' && $data['supplier_id'] !== null) ? (int) $data['supplier_id'] : null)
                : $locked->supplier_id;
            $sourceName = array_key_exists('source_name', $data)
                ? $this->nullableTrim($data['source_name'] ?? null)
                : $locked->source_name;
            if ($supplierId === null && $sourceName === null) {
                $sourceName = 'Gudang / Pengadaan';
            }

            $attachmentPath = $locked->attachment_path;
            if ($attachment) {
                if ($attachmentPath && Storage::disk('local')->exists($attachmentPath)) {
                    Storage::disk('local')->delete($attachmentPath);
                }
                $attachmentPath = $attachment->store('goods_receipts/'.$receiptDate->format('Ym'), 'local');
            }

            $isPosted = $locked->status === DocumentStatus::POSTED;
            $linesChanged = true;

            if ($isPosted) {
                $hasExplicitBatch = collect($data['items'] ?? [])->contains(
                    fn ($line): bool => $this->nullableTrim($line['batch_number'] ?? null) !== null
                );

                $existingSignature = $this->buildLineSignature(
                    $locked->items()->get()->map(fn ($line): array => [
                        'item_id' => (int) $line->item_id,
                        'input_unit_id' => (int) $line->input_unit_id,
                        'input_qty' => number_format((float) $line->input_qty, 4, '.', ''),
                        'expiry_date' => $line->expiry_date?->toDateString() ?? '',
                        'batch_number' => (string) ($line->batch_number ?? ''),
                    ])->all(),
                    $hasExplicitBatch,
                );

                $newSignature = $this->buildLineSignature(
                    array_map(fn (array $line): array => [
                        'item_id' => (int) $line['item_id'],
                        'input_unit_id' => (int) $line['input_unit_id'],
                        'input_qty' => (string) $line['input_qty'],
                        'expiry_date' => (string) ($line['expiry_date'] ?? ''),
                        'batch_number' => (string) ($line['batch_number'] ?? ''),
                    ], $preparedLines),
                    $hasExplicitBatch,
                );

                $linesChanged = $existingSignature !== $newSignature;
            }

            if ($isPosted && $linesChanged) {
                $this->rollbackPostedLines(
                    $locked,
                    $actor,
                    now(),
                    "Koreksi edit catatan: {$locked->receipt_number}"
                );
            }

            $locked->forceFill([
                'supplier_id' => $supplierId,
                'source_name' => $sourceName,
                'receipt_date' => $receiptDate->toDateString(),
                'supplier_invoice_no' => $this->nullableTrim($data['supplier_invoice_no'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'attachment_path' => $attachmentPath,
            ])->save();

            if (! $isPosted || $linesChanged) {
                $locked->items()->delete();
                $locked->items()->createMany($preparedLines);

                if ($isPosted) {
                    $this->applyPostedLines($locked, $actor, $this->resolveMovementAt($locked, now()));
                }
            } else {
                $this->ledgerService->syncMovementDate(
                    referenceType: 'goods_receipt',
                    referenceId: (int) $locked->id,
                    movementType: MovementType::RECEIPT,
                    transactionDate: $receiptDate,
                );

                if ($oldReceiptDate !== null && $oldReceiptDate !== $receiptDate->toDateString()) {
                    $batchIds = $locked->items()->whereNotNull('batch_id')->pluck('batch_id')->unique()->all();
                    if ($batchIds !== []) {
                        ItemBatch::query()
                            ->whereIn('id', $batchIds)
                            ->whereDate('received_date', $oldReceiptDate)
                            ->update(['received_date' => $receiptDate->toDateString()]);
                    }
                }
            }

            $this->auditLogger->log(
                event: 'goods_receipt.updated',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: array_merge(
                    $locked->only(['supplier_id', 'source_name', 'receipt_date', 'supplier_invoice_no', 'notes']),
                    ['lines_count' => count($preparedLines), 'lines_changed' => $linesChanged]
                ),
                actor: $actor,
            );

            return $locked->load(['supplier', 'items.item.baseUnit', 'items.inputUnit', 'items.storageLocation']);
        });
    }

    public function deleteDraft(GoodsReceipt $receipt, User $actor): void
    {
        DB::transaction(function () use ($receipt, $actor): void {
            $locked = GoodsReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === DocumentStatus::POSTED) {
                $this->rollbackPostedLines(
                    $locked,
                    $actor,
                    now(),
                    "Hapus catatan: {$locked->receipt_number}"
                );
            }

            if ($locked->attachment_path && Storage::disk('local')->exists($locked->attachment_path)) {
                Storage::disk('local')->delete($locked->attachment_path);
            }

            $oldValues = $locked->only(['receipt_number', 'supplier_id', 'source_name', 'status']);
            $locked->items()->delete();
            $locked->delete();

            $this->auditLogger->log(
                event: 'goods_receipt.deleted',
                auditable: $locked,
                oldValues: $oldValues,
                actor: $actor,
            );
        });
    }

    public function post(GoodsReceipt $receipt, User $actor, ?string $idempotencyKey = null): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $actor, $idempotencyKey): GoodsReceipt {
            $locked = GoodsReceipt::query()
                ->whereKey($receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            $cleanKey = $this->nullableTrim($idempotencyKey);

            if (
                $locked->status === DocumentStatus::POSTED
                && $cleanKey !== null
                && $locked->idempotency_key === $cleanKey
            ) {
                return $locked->load(['supplier', 'items.item.baseUnit', 'items.inputUnit', 'items.batch']);
            }

            if ($locked->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => 'Dokumen barang masuk ini sudah diposting atau dibatalkan.',
                ]);
            }

            $postedAt = now();
            $movementAt = $this->resolveMovementAt($locked, $postedAt);
            $linesCount = $this->applyPostedLines($locked, $actor, $movementAt);

            $locked->forceFill([
                'status' => DocumentStatus::POSTED->value,
                'posted_by' => $actor->id,
                'posted_at' => $postedAt,
                'idempotency_key' => $cleanKey,
            ])->save();

            $this->auditLogger->log(
                event: 'goods_receipt.posted',
                auditable: $locked,
                oldValues: ['status' => DocumentStatus::DRAFT->value],
                newValues: [
                    'status' => DocumentStatus::POSTED->value,
                    'receipt_number' => $locked->receipt_number,
                    'lines_count' => $linesCount,
                ],
                actor: $actor,
            );

            return $locked->load(['supplier', 'items.item.baseUnit', 'items.inputUnit', 'items.batch']);
        });
    }

    public function reverse(GoodsReceipt $receipt, string $reason, User $actor): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $reason, $actor): GoodsReceipt {
            $locked = GoodsReceipt::query()
                ->whereKey($receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== DocumentStatus::POSTED) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya dokumen berstatus terposting yang dapat dibatalkan (reversal).',
                ]);
            }

            $this->rollbackPostedLines($locked, $actor, now(), "Reversal: {$reason}");

            $locked->forceFill([
                'status' => DocumentStatus::REVERSED->value,
                'reversal_reason' => trim($reason),
            ])->save();

            $this->auditLogger->log(
                event: 'goods_receipt.reversed',
                auditable: $locked,
                oldValues: ['status' => DocumentStatus::POSTED->value],
                newValues: [
                    'status' => DocumentStatus::REVERSED->value,
                    'receipt_number' => $locked->receipt_number,
                ],
                reason: trim($reason),
                actor: $actor,
            );

            return $locked->load(['supplier', 'items.item.baseUnit', 'items.inputUnit', 'items.batch']);
        });
    }

    private function applyPostedLines(GoodsReceipt $locked, User $actor, CarbonInterface $postedAt): int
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

        $unitCostOptional = (bool) SystemSetting::getValue('unit_cost_optional', true);

        foreach ($lines as $line) {
            $item = $line->item;
            $baseQty = number_format((float) $line->base_qty, 4, '.', '');
            $unitCost = $line->unit_cost !== null
                ? number_format((float) $line->unit_cost, 2, '.', '')
                : null;

            if (! $unitCostOptional && $unitCost === null) {
                throw ValidationException::withMessages([
                    'items' => "Harga satuan wajib diisi untuk barang {$item->name}.",
                ]);
            }

            $batchId = null;

            if ($item->track_batch) {
                $expiryDate = $line->expiry_date?->toDateString();
                if ($item->track_expiry && $expiryDate === null) {
                    throw ValidationException::withMessages([
                        'items' => "Tanggal kadaluarsa wajib diisi untuk barang {$item->name}.",
                    ]);
                }

                $batchNumber = $this->nullableTrim($line->batch_number);
                if ($batchNumber === null) {
                    $batchNumber = $expiryDate !== null
                        ? 'EXP-'.Carbon::parse($expiryDate)->format('Ymd')
                        : 'LOT-'.$locked->receipt_date->format('Ymd');
                }

                $batch = ItemBatch::query()
                    ->where('warehouse_id', $locked->warehouse_id)
                    ->where('item_id', $item->id)
                    ->where('batch_number', $batchNumber)
                    ->lockForUpdate()
                    ->first();

                if ($batch) {
                    if (
                        $batch->expiry_date !== null
                        && $expiryDate !== null
                        && $batch->expiry_date->toDateString() !== $expiryDate
                    ) {
                        throw ValidationException::withMessages([
                            'items' => "Batch {$batchNumber} ({$item->name}) sudah terdaftar dengan tanggal kedaluwarsa berbeda ({$batch->expiry_date->toDateString()}).",
                        ]);
                    }

                    $newReceived = bcadd(number_format((float) $batch->qty_received, 4, '.', ''), $baseQty, 4);
                    $newRemaining = bcadd(number_format((float) $batch->qty_remaining, 4, '.', ''), $baseQty, 4);
                    $effectiveExpiry = $batch->expiry_date?->toDateString() ?? $expiryDate;
                    $isExpired = $effectiveExpiry !== null && Carbon::parse($effectiveExpiry)->lt(today());

                    $batch->forceFill([
                        'expiry_date' => $effectiveExpiry,
                        'storage_location_id' => $line->storage_location_id ?? $batch->storage_location_id,
                        'supplier_id' => $batch->supplier_id ?? $locked->supplier_id,
                        'qty_received' => $newReceived,
                        'qty_remaining' => $newRemaining,
                        'unit_cost' => $unitCost ?? $batch->unit_cost,
                        'status' => $isExpired ? BatchStatus::EXPIRED->value : BatchStatus::ACTIVE->value,
                    ])->save();
                } else {
                    $isExpired = $expiryDate !== null && Carbon::parse($expiryDate)->lt(today());

                    $batch = ItemBatch::query()->create([
                        'warehouse_id' => $locked->warehouse_id,
                        'storage_location_id' => $line->storage_location_id,
                        'item_id' => $item->id,
                        'supplier_id' => $locked->supplier_id,
                        'batch_number' => $batchNumber,
                        'expiry_date' => $expiryDate,
                        'qty_received' => $baseQty,
                        'qty_remaining' => $baseQty,
                        'unit_cost' => $unitCost,
                        'received_date' => $locked->receipt_date->toDateString(),
                        'status' => $isExpired ? BatchStatus::EXPIRED->value : BatchStatus::ACTIVE->value,
                    ]);
                }

                $batchId = $batch->id;
                $line->forceFill(['batch_id' => $batchId])->save();
            }

            $this->ledgerService->recordMovement(
                warehouseId: (int) $locked->warehouse_id,
                itemId: (int) $item->id,
                batchId: $batchId,
                movementType: MovementType::RECEIPT,
                referenceType: 'goods_receipt',
                referenceId: (int) $locked->id,
                referenceNumber: $locked->receipt_number,
                qtyChange: $baseQty,
                unitCost: $unitCost,
                notes: $locked->notes,
                actor: $actor,
                movedAt: $postedAt,
            );
        }

        return $lines->count();
    }

    private function rollbackPostedLines(GoodsReceipt $locked, User $actor, CarbonInterface $at, string $note): void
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
            $negativeQty = bcmul($baseQty, '-1', 4);
            $batchId = $line->batch_id ? (int) $line->batch_id : null;

            if ($batchId !== null) {
                /** @var ItemBatch|null $batch */
                $batch = $lockedBatches->get($batchId);
                if (! $batch) {
                    throw ValidationException::withMessages([
                        'stock' => "Batch tidak ditemukan untuk perubahan {$line->item->name}.",
                    ]);
                }

                $available = number_format((float) $batch->qty_remaining, 4, '.', '');
                if (bccomp($available, $baseQty, 4) < 0) {
                    throw ValidationException::withMessages([
                        'stock' => "Tidak dapat mengubah/menghapus catatan karena stok {$line->item->name} sudah terpakai (sisa tersedia: ".rtrim(rtrim($available, '0'), '.').', dibutuhkan: '.rtrim(rtrim($baseQty, '0'), '.').').',
                    ]);
                }

                $newRemaining = bcsub($available, $baseQty, 4);
                $newReceived = bcsub(number_format((float) $batch->qty_received, 4, '.', ''), $baseQty, 4);
                if (bccomp($newReceived, '0.0000', 4) < 0) {
                    $newReceived = '0.0000';
                }

                $newStatus = bccomp($newRemaining, '0.0000', 4) === 0
                    ? BatchStatus::DEPLETED->value
                    : ($batch->isExpired() ? BatchStatus::EXPIRED->value : BatchStatus::ACTIVE->value);

                $batch->forceFill([
                    'qty_received' => $newReceived,
                    'qty_remaining' => $newRemaining,
                    'status' => $newStatus,
                ])->save();
            }

            $this->ledgerService->recordMovement(
                warehouseId: (int) $locked->warehouse_id,
                itemId: (int) $line->item_id,
                batchId: $batchId,
                movementType: MovementType::REVERSAL,
                referenceType: 'goods_receipt',
                referenceId: (int) $locked->id,
                referenceNumber: $locked->receipt_number,
                qtyChange: $negativeQty,
                unitCost: $line->unit_cost !== null ? number_format((float) $line->unit_cost, 2, '.', '') : null,
                notes: $note,
                actor: $actor,
                movedAt: $at,
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function buildLineSignature(array $lines, bool $includeBatchNumber = true): string
    {
        $normalized = array_map(
            fn (array $l): string => implode('|', [
                $l['item_id'],
                $l['input_unit_id'],
                $l['input_qty'],
                $l['expiry_date'],
                $includeBatchNumber ? $l['batch_number'] : '',
            ]),
            $lines
        );
        sort($normalized);

        return implode(';;', $normalized);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array<int, array<string, mixed>>
     */
    private function prepareLines(array $rawLines, ?Carbon $receiptDate = null): array
    {
        if ($rawLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu barang harus ditambahkan.',
            ]);
        }

        $unitCostOptional = (bool) SystemSetting::getValue('unit_cost_optional', true);
        $effectiveDate = $receiptDate ?? today();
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

            $batchNumber = $this->nullableTrim($line['batch_number'] ?? null);
            $expiryDate = $this->nullableTrim($line['expiry_date'] ?? null);
            $unitCost = isset($line['unit_cost']) && $line['unit_cost'] !== '' && $line['unit_cost'] !== null
                ? number_format((float) $line['unit_cost'], 2, '.', '')
                : null;

            if ($item->track_expiry && $expiryDate === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.expiry_date" => "Tanggal kadaluarsa wajib diisi untuk {$item->name}.",
                ]);
            }

            if ($item->track_batch && $batchNumber === null) {
                $batchNumber = $expiryDate !== null
                    ? 'EXP-'.Carbon::parse($expiryDate)->format('Ymd')
                    : 'LOT-'.$effectiveDate->format('Ymd');
            }

            if (! $unitCostOptional && $unitCost === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => "Harga satuan wajib diisi untuk {$item->name}.",
                ]);
            }

            $prepared[] = [
                'item_id' => $item->id,
                'batch_id' => null,
                'storage_location_id' => isset($line['storage_location_id']) && $line['storage_location_id'] !== ''
                    ? (int) $line['storage_location_id']
                    : null,
                'batch_number' => $item->track_batch ? $batchNumber : null,
                'expiry_date' => $item->track_expiry ? $expiryDate : null,
                'input_unit_id' => $unit->id,
                'input_qty' => number_format((float) $line['input_qty'], 4, '.', ''),
                'conversion_factor' => $converted['conversion_factor'],
                'base_qty' => $converted['base_qty'],
                'unit_cost' => $unitCost,
            ];
        }

        return $prepared;
    }

    private function resolveMovementAt(GoodsReceipt $receipt, CarbonInterface $referenceTime): Carbon
    {
        if ($receipt->receipt_date) {
            return Carbon::parse($receipt->receipt_date->toDateString())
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
