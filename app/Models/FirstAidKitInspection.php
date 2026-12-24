<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FirstAidKitInspection extends Model
{
    protected $fillable = [
        'first_aid_kit_id',
        'inspected_at',
        'inspected_by',
        'box_condition',
        'seal_intact',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'inspected_at' => 'date',
            'seal_intact' => 'boolean',
        ];
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(FirstAidKit::class, 'first_aid_kit_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FirstAidKitInspectionItem::class, 'inspection_id');
    }

    public function refills(): HasMany
    {
        return $this->hasMany(FirstAidKitRefill::class, 'inspection_id');
    }
}
