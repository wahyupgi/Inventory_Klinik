<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Unit extends Model
{
    public const ACTIVE_OPTIONS_CACHE_KEY = 'master.units.active';

    protected $fillable = [
        'code',
        'name',
        'allow_decimal',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'allow_decimal' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::clearOptionsCache());
        static::deleted(fn () => static::clearOptionsCache());
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, allow_decimal: bool}>
     */
    public static function activeOptionsCached(): array
    {
        return Cache::remember(self::ACTIVE_OPTIONS_CACHE_KEY, 300, fn (): array => static::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'allow_decimal'])
            ->map(fn (self $u) => [
                'id' => $u->id,
                'code' => $u->code,
                'name' => $u->name,
                'allow_decimal' => $u->allow_decimal,
            ])
            ->all()
        );
    }

    public static function clearOptionsCache(): void
    {
        Cache::forget(self::ACTIVE_OPTIONS_CACHE_KEY);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'base_unit_id');
    }

    public function fromUnitConversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class, 'from_unit_id');
    }

    public function toUnitConversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class, 'to_unit_id');
    }
}
