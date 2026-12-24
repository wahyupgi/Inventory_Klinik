<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FirstAidKit extends Model
{
    protected $fillable = [
        'code',
        'name',
        'location',
        'pic_name',
        'kit_type',
        'check_interval_days',
        'last_checked_at',
        'last_checked_by',
        'last_condition',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'check_interval_days' => 'integer',
            'last_checked_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FirstAidKitItem::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(FirstAidKitInspection::class);
    }

    public function refills(): HasMany
    {
        return $this->hasMany(FirstAidKitRefill::class);
    }

    public function lastChecker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_checked_by');
    }

    public function isOverdueForCheck(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->last_checked_at === null) {
            return true;
        }

        $interval = max(1, (int) $this->check_interval_days);

        return $this->last_checked_at->copy()->startOfDay()->addDays($interval)->lte(today());
    }

    public function needsRefill(): bool
    {
        if ($this->relationLoaded('items')) {
            return $this->items->contains(
                fn (FirstAidKitItem $line): bool => (float) $line->current_qty < (float) $line->standard_qty
            );
        }

        return $this->items()->whereColumn('current_qty', '<', 'standard_qty')->exists();
    }
}
