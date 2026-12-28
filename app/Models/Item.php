<?php

namespace App\Models;

use App\Enums\ItemType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Item extends Model
{
    public const SKU_SUGGESTIONS_CACHE_KEY = 'master.items.sku_suggestions';

    protected $fillable = [
        'sku',
        'barcode',
        'name',
        'generic_name',
        'category_id',
        'base_unit_id',
        'item_type',
        'track_batch',
        'track_expiry',
        'min_stock',
        'max_stock',
        'storage_requirement',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'item_type' => ItemType::class,
            'track_batch' => 'boolean',
            'track_expiry' => 'boolean',
            'min_stock' => 'decimal:4',
            'max_stock' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::SKU_SUGGESTIONS_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::SKU_SUGGESTIONS_CACHE_KEY));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class);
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

    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function goodsIssueItems(): HasMany
    {
        return $this->hasMany(GoodsIssueItem::class);
    }

    public function stockOpnameItems(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    public function purchaseRequestItems(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function firstAidKitItems(): HasMany
    {
        return $this->hasMany(FirstAidKitItem::class);
    }

    public function firstAidKitInspectionItems(): HasMany
    {
        return $this->hasMany(FirstAidKitInspectionItem::class);
    }

    public function patientVisitItems(): HasMany
    {
        return $this->hasMany(PatientVisitItem::class);
    }
}
