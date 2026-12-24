<?php

namespace App\Models;

use App\Enums\ItemType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class ItemCategory extends Model
{
    public const ACTIVE_OPTIONS_CACHE_KEY = 'master.categories.active';

    public const PARENT_OPTIONS_CACHE_KEY = 'master.categories.parents';

    protected $fillable = [
        'parent_id',
        'code',
        'name',
        'item_type',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'item_type' => ItemType::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::clearOptionsCache());
        static::deleted(fn () => static::clearOptionsCache());
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, item_type: string}>
     */
    public static function activeOptionsCached(): array
    {
        return Cache::remember(self::ACTIVE_OPTIONS_CACHE_KEY, 300, fn (): array => static::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'item_type'])
            ->map(fn (self $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'item_type' => $c->item_type->value,
            ])
            ->all()
        );
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, item_type: string, is_active: bool}>
     */
    public static function parentOptionsCached(): array
    {
        return Cache::remember(self::PARENT_OPTIONS_CACHE_KEY, 300, fn (): array => static::query()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'item_type', 'is_active'])
            ->map(fn (self $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'item_type' => $c->item_type->value,
                'is_active' => $c->is_active,
            ])
            ->all()
        );
    }

    public static function clearOptionsCache(): void
    {
        Cache::forget(self::ACTIVE_OPTIONS_CACHE_KEY);
        Cache::forget(self::PARENT_OPTIONS_CACHE_KEY);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'category_id');
    }
}
