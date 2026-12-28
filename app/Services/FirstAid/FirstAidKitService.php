<?php

namespace App\Services\FirstAid;

use App\Enums\IssueType;
use App\Models\FirstAidKit;
use App\Models\FirstAidKitInspection;
use App\Models\FirstAidKitInspectionItem;
use App\Models\FirstAidKitItem;
use App\Models\FirstAidKitRefill;
use App\Models\GoodsIssue;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\GoodsIssueService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FirstAidKitService
{
    public function __construct(
        private readonly GoodsIssueService $goodsIssueService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function generateNextCode(): string
    {
        $existingCodes = FirstAidKit::query()
            ->where('code', 'like', 'P3K-%')
            ->pluck('code');

        $maxNumber = 0;
        foreach ($existingCodes as $code) {
            if (preg_match('/^P3K-(\d+)$/', $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return sprintf('P3K-%03d', $maxNumber + 1);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createKit(array $data, User $actor): FirstAidKit
    {
        return DB::transaction(function () use ($data, $actor): FirstAidKit {
            $defaultInterval = (int) SystemSetting::getValue('p3k_check_interval_days', 30);
            $code = $this->nullableTrim($data['code'] ?? null);
            $code = $code !== null ? strtoupper($code) : $this->generateNextCode();

            $kit = FirstAidKit::query()->create([
                'code' => $code,
                'name' => trim((string) $data['name']),
                'location' => trim((string) $data['location']),
                'pic_name' => $this->nullableTrim($data['pic_name'] ?? null),
                'kit_type' => $this->nullableTrim($data['kit_type'] ?? null) ?? 'A',
                'check_interval_days' => (int) ($data['check_interval_days'] ?? $defaultInterval),
                'last_condition' => 'good',
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $itemsInput = $data['items'] ?? [];
            foreach ($itemsInput as $line) {
                $standardQty = number_format((float) $line['standard_qty'], 4, '.', '');
                $currentQty = isset($line['current_qty']) && $line['current_qty'] !== '' && $line['current_qty'] !== null
                    ? number_format((float) $line['current_qty'], 4, '.', '')
                    : '0.0000';

                FirstAidKitItem::query()->create([
                    'first_aid_kit_id' => $kit->id,
                    'item_id' => (int) $line['item_id'],
                    'standard_qty' => $standardQty,
                    'current_qty' => $currentQty,
                    'nearest_expiry_date' => $this->nullableTrim($line['nearest_expiry_date'] ?? null),
                ]);
            }

            $kit->load('items');
            $kit->forceFill([
                'last_condition' => $this->evaluateKitCondition($kit, false),
            ])->save();

            $this->auditLogger->log(
                event: 'first_aid_kit.created',
                auditable: $kit,
                newValues: [
                    'code' => $kit->code,
                    'name' => $kit->name,
                    'location' => $kit->location,
                    'items_count' => $kit->items->count(),
                ],
                actor: $actor,
            );

            return $kit->load(['items.item.baseUnit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateKit(FirstAidKit $kit, array $data, User $actor): FirstAidKit
    {
        return DB::transaction(function () use ($kit, $data, $actor): FirstAidKit {
            $locked = FirstAidKit::query()->whereKey($kit->id)->lockForUpdate()->firstOrFail();
            $oldValues = $locked->only(['name', 'location', 'pic_name', 'kit_type', 'check_interval_days', 'notes', 'is_active']);

            $locked->forceFill([
                'name' => trim((string) $data['name']),
                'location' => trim((string) $data['location']),
                'pic_name' => $this->nullableTrim($data['pic_name'] ?? null),
                'kit_type' => $this->nullableTrim($data['kit_type'] ?? null) ?? $locked->kit_type,
                'check_interval_days' => (int) ($data['check_interval_days'] ?? $locked->check_interval_days),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? $locked->is_active),
            ])->save();

            if (array_key_exists('items', $data) && is_array($data['items'])) {
                $existingByItem = $locked->items()->get()->keyBy('item_id');
                $keptItemIds = [];

                foreach ($data['items'] as $line) {
                    $itemId = (int) $line['item_id'];
                    $keptItemIds[] = $itemId;
                    $standardQty = number_format((float) $line['standard_qty'], 4, '.', '');
                    $existing = $existingByItem->get($itemId);

                    if ($existing) {
                        $updates = ['standard_qty' => $standardQty];
                        if (array_key_exists('current_qty', $line) && $line['current_qty'] !== '' && $line['current_qty'] !== null) {
                            $updates['current_qty'] = number_format((float) $line['current_qty'], 4, '.', '');
                        }
                        if (array_key_exists('nearest_expiry_date', $line)) {
                            $updates['nearest_expiry_date'] = $this->nullableTrim($line['nearest_expiry_date']);
                        }
                        $existing->forceFill($updates)->save();
                    } else {
                        FirstAidKitItem::query()->create([
                            'first_aid_kit_id' => $locked->id,
                            'item_id' => $itemId,
                            'standard_qty' => $standardQty,
                            'current_qty' => isset($line['current_qty']) && $line['current_qty'] !== '' && $line['current_qty'] !== null
                                ? number_format((float) $line['current_qty'], 4, '.', '')
                                : '0.0000',
                            'nearest_expiry_date' => $this->nullableTrim($line['nearest_expiry_date'] ?? null),
                        ]);
                    }
                }

                $locked->items()
                    ->when($keptItemIds !== [], fn ($q) => $q->whereNotIn('item_id', $keptItemIds))
                    ->when($keptItemIds === [], fn ($q) => $q)
                    ->delete();
            }

            $locked->load('items');
            $isDamaged = $locked->last_condition === 'damaged';
            $locked->forceFill([
                'last_condition' => $this->evaluateKitCondition($locked, $isDamaged),
            ])->save();

            $this->auditLogger->log(
                event: 'first_aid_kit.updated',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: $locked->only(['name', 'location', 'pic_name', 'kit_type', 'check_interval_days', 'notes', 'is_active']),
                actor: $actor,
            );

            return $locked->load(['items.item.baseUnit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordInspection(FirstAidKit $kit, array $data, User $actor): FirstAidKitInspection
    {
        return DB::transaction(function () use ($kit, $data, $actor): FirstAidKitInspection {
            $locked = FirstAidKit::query()->whereKey($kit->id)->lockForUpdate()->firstOrFail();
            $inspectedDate = Carbon::parse((string) $data['inspected_at']);
            $sealIntact = (bool) ($data['seal_intact'] ?? true);
            $requestedCondition = (string) ($data['box_condition'] ?? 'good');

            $existingItems = $locked->items()->get()->keyBy('item_id');
            $hasShortageOrExpired = false;
            $preparedLines = [];

            foreach ($data['items'] as $line) {
                $itemId = (int) $line['item_id'];
                /** @var FirstAidKitItem|null $kitItem */
                $kitItem = $existingItems->get($itemId);
                $standardQty = $kitItem
                    ? (float) $kitItem->standard_qty
                    : (float) ($line['standard_qty'] ?? 0);
                $actualQty = max(0, (float) $line['actual_qty']);
                $expiredOrDamagedQty = max(0, (float) ($line['expired_or_damaged_qty'] ?? 0));
                $shortageQty = max(0, $standardQty - $actualQty);
                $nearestExpiry = $this->nullableTrim($line['nearest_expiry_date'] ?? null);

                if ($shortageQty > 0 || $expiredOrDamagedQty > 0) {
                    $hasShortageOrExpired = true;
                }

                $preparedLines[] = [
                    'item_id' => $itemId,
                    'standard_qty' => number_format($standardQty, 4, '.', ''),
                    'actual_qty' => number_format($actualQty, 4, '.', ''),
                    'shortage_qty' => number_format($shortageQty, 4, '.', ''),
                    'expired_or_damaged_qty' => number_format($expiredOrDamagedQty, 4, '.', ''),
                    'notes' => $this->nullableTrim($line['notes'] ?? null),
                ];

                if ($kitItem) {
                    $kitItem->forceFill([
                        'current_qty' => number_format($actualQty, 4, '.', ''),
                        'nearest_expiry_date' => $nearestExpiry ?? $kitItem->nearest_expiry_date,
                    ])->save();
                } else {
                    FirstAidKitItem::query()->create([
                        'first_aid_kit_id' => $locked->id,
                        'item_id' => $itemId,
                        'standard_qty' => number_format($standardQty, 4, '.', ''),
                        'current_qty' => number_format($actualQty, 4, '.', ''),
                        'nearest_expiry_date' => $nearestExpiry,
                    ]);
                }
            }

            if (! $sealIntact || $requestedCondition === 'damaged') {
                $effectiveCondition = 'damaged';
            } elseif ($hasShortageOrExpired) {
                $effectiveCondition = 'needs_refill';
            } else {
                $effectiveCondition = 'good';
            }

            $inspection = FirstAidKitInspection::query()->create([
                'first_aid_kit_id' => $locked->id,
                'inspected_at' => $inspectedDate->toDateString(),
                'inspected_by' => $actor->id,
                'box_condition' => $effectiveCondition,
                'seal_intact' => $sealIntact,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);

            $inspection->items()->createMany($preparedLines);

            $locked->forceFill([
                'last_checked_at' => $inspectedDate->copy()->setTimeFrom(now()),
                'last_checked_by' => $actor->id,
                'last_condition' => $effectiveCondition,
            ])->save();

            $this->auditLogger->log(
                event: 'first_aid_kit.inspected',
                auditable: $locked,
                newValues: [
                    'inspection_id' => $inspection->id,
                    'inspected_at' => $inspectedDate->toDateString(),
                    'box_condition' => $effectiveCondition,
                    'seal_intact' => $sealIntact,
                ],
                actor: $actor,
            );

            return $inspection->load(['items.item.baseUnit', 'inspector:id,name']);
        });
    }

    /**
     * Refill a factory First Aid Kit and atomically deduct clinic stock via GoodsIssue (p3k_refill).
     *
     * @param  array<string, mixed>  $data
     */
    public function refillKit(FirstAidKit $kit, array $data, User $actor): FirstAidKitRefill
    {
        return DB::transaction(function () use ($kit, $data, $actor): FirstAidKitRefill {
            $locked = FirstAidKit::query()->whereKey($kit->id)->lockForUpdate()->firstOrFail();

            $lines = array_values(array_filter(
                $data['items'] ?? [],
                fn (array $line): bool => isset($line['qty']) && (float) $line['qty'] > 0
            ));

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'items' => 'Minimal satu barang dengan jumlah lebih dari nol wajib diisi.',
                ]);
            }

            $refilledDate = Carbon::parse((string) $data['refilled_at']);
            $notes = $this->nullableTrim($data['notes'] ?? null);

            $issueDraft = $this->goodsIssueService->createDraft([
                'issue_date' => $refilledDate->toDateString(),
                'issue_type' => IssueType::P3K_REFILL->value,
                'first_aid_kit_id' => $locked->id,
                'recipient_unit' => "{$locked->name} ({$locked->location})",
                'reference_code' => $locked->code,
                'notes' => $notes ?? "Isi ulang otomatis {$locked->name}",
                'items' => array_map(fn (array $line): array => [
                    'item_id' => (int) $line['item_id'],
                    'input_unit_id' => $line['input_unit_id'] ?? null,
                    'input_qty' => (float) $line['qty'],
                ], $lines),
            ], $actor);

            $postedIssue = $this->goodsIssueService->post($issueDraft, $actor);

            $refill = FirstAidKitRefill::query()->create([
                'first_aid_kit_id' => $locked->id,
                'goods_issue_id' => $postedIssue->id,
                'inspection_id' => isset($data['inspection_id']) && $data['inspection_id'] !== '' ? (int) $data['inspection_id'] : null,
                'refilled_at' => $refilledDate->toDateString(),
                'refilled_by' => $actor->id,
                'notes' => $notes,
            ]);

            $existingItems = $locked->items()->get()->keyBy('item_id');

            foreach ($lines as $line) {
                $itemId = (int) $line['item_id'];
                $addQty = number_format((float) $line['qty'], 4, '.', '');
                /** @var FirstAidKitItem|null $kitItem */
                $kitItem = $existingItems->get($itemId);

                if ($kitItem) {
                    $newQty = bcadd(number_format((float) $kitItem->current_qty, 4, '.', ''), $addQty, 4);
                    $kitItem->forceFill(['current_qty' => $newQty])->save();
                } else {
                    $newKitItem = FirstAidKitItem::query()->create([
                        'first_aid_kit_id' => $locked->id,
                        'item_id' => $itemId,
                        'standard_qty' => $addQty,
                        'current_qty' => $addQty,
                    ]);
                    $existingItems->put($itemId, $newKitItem);
                }
            }

            $locked->load('items');
            $isDamaged = $locked->last_condition === 'damaged';
            $locked->forceFill([
                'last_condition' => $this->evaluateKitCondition($locked, $isDamaged),
            ])->save();

            $this->auditLogger->log(
                event: 'first_aid_kit.refilled',
                auditable: $locked,
                newValues: [
                    'refill_id' => $refill->id,
                    'goods_issue_number' => $postedIssue->issue_number,
                    'refilled_at' => $refilledDate->toDateString(),
                    'lines_count' => count($lines),
                ],
                actor: $actor,
            );

            return $refill->load(['goodsIssue.items.item.baseUnit', 'refiller:id,name']);
        });
    }

    public function toggleStatus(FirstAidKit $kit, User $actor): FirstAidKit
    {
        $oldStatus = $kit->is_active;
        $kit->forceFill(['is_active' => ! $oldStatus])->save();

        $this->auditLogger->log(
            event: 'first_aid_kit.status_changed',
            auditable: $kit,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $kit->is_active],
            actor: $actor,
        );

        return $kit;
    }

    public function deleteKit(FirstAidKit $kit, User $actor): void
    {
        if ($kit->inspections()->exists() || $kit->refills()->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Kotak P3K sudah memiliki riwayat pengecekan atau isi ulang. Nonaktifkan saja jika sudah tidak digunakan.',
            ]);
        }

        DB::transaction(function () use ($kit, $actor): void {
            $oldValues = $kit->only(['code', 'name', 'location']);
            $kit->items()->delete();
            $kit->delete();

            $this->auditLogger->log(
                event: 'first_aid_kit.deleted',
                auditable: $kit,
                oldValues: $oldValues,
                actor: $actor,
            );
        });
    }

    public function forceDeleteKit(FirstAidKit $kit, User $actor): void
    {
        DB::transaction(function () use ($kit, $actor): void {
            $oldValues = $kit->only(['code', 'name', 'location']);
            $inspectionIds = $kit->inspections()->pluck('id')->all();

            $deletedInspectionItems = $inspectionIds !== []
                ? FirstAidKitInspectionItem::query()->whereIn('inspection_id', $inspectionIds)->delete()
                : 0;
            $deletedRefills = $kit->refills()->delete();
            $deletedInspections = $kit->inspections()->delete();
            $deletedItems = $kit->items()->delete();

            GoodsIssue::query()
                ->where('first_aid_kit_id', $kit->id)
                ->update(['first_aid_kit_id' => null]);

            $kit->delete();

            $this->auditLogger->log(
                event: 'first_aid_kit.force_deleted',
                auditable: $kit,
                oldValues: $oldValues,
                newValues: [
                    'deleted_relations' => [
                        'items' => $deletedItems,
                        'inspections' => $deletedInspections,
                        'inspection_items' => $deletedInspectionItems,
                        'refills' => $deletedRefills,
                    ],
                ],
                reason: 'force_delete',
                actor: $actor,
            );
        });
    }

    private function evaluateKitCondition(FirstAidKit $kit, bool $keepDamaged): string
    {
        if ($keepDamaged) {
            return 'damaged';
        }

        $needsRefill = $kit->items->contains(
            fn (FirstAidKitItem $line): bool => (float) $line->current_qty < (float) $line->standard_qty
        );

        return $needsRefill ? 'needs_refill' : 'good';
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
