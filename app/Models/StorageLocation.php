<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class StorageLocation extends Model
{
    protected $fillable = [
        'warehouse_id',
        'code',
        'name',
        'zone_type',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $location) => static::clearSummaryCache((int) $location->warehouse_id));
        static::deleted(fn (self $location) => static::clearSummaryCache((int) $location->warehouse_id));
    }

    public static function summaryCacheKey(int $warehouseId): string
    {
        return "warehouse.{$warehouseId}.locations_summary";
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, zone_type: string|null, description: string|null}>
     */
    public static function activeSummaryCached(int $warehouseId): array
    {
        return Cache::remember(
            self::summaryCacheKey($warehouseId),
            300,
            fn (): array => static::query()
                ->where('warehouse_id', $warehouseId)
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'zone_type', 'description'])
                ->map(fn (self $loc) => [
                    'id' => $loc->id,
                    'code' => $loc->code,
                    'name' => $loc->name,
                    'zone_type' => $loc->zone_type,
                    'description' => $loc->description,
                ])
                ->all()
        );
    }

    public static function clearSummaryCache(int $warehouseId): void
    {
        Cache::forget(self::summaryCacheKey($warehouseId));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ItemBatch::class);
    }
}
