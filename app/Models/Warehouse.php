<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Warehouse extends Model
{
    public const DEFAULT_CACHE_KEY = 'warehouse.default_active';

    protected $fillable = [
        'code',
        'name',
        'address',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::clearDefaultCache());
        static::deleted(fn () => static::clearDefaultCache());
    }

    public static function defaultActive(): ?self
    {
        $cached = Cache::remember(self::DEFAULT_CACHE_KEY, 300, function (): ?array {
            $warehouse = static::query()
                ->active()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first(['id', 'code', 'name', 'address', 'is_default', 'is_active']);

            return $warehouse?->toArray();
        });

        if ($cached === null) {
            return null;
        }

        $model = new static;
        $model->forceFill($cached);
        $model->exists = true;

        return $model;
    }

    public static function clearDefaultCache(): void
    {
        Cache::forget(self::DEFAULT_CACHE_KEY);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    public function storageLocations(): HasMany
    {
        return $this->hasMany(StorageLocation::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ItemBatch::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
