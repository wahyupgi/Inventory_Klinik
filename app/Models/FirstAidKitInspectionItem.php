<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FirstAidKitInspectionItem extends Model
{
    protected $fillable = [
        'inspection_id',
        'item_id',
        'standard_qty',
        'actual_qty',
        'shortage_qty',
        'expired_or_damaged_qty',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'standard_qty' => 'decimal:4',
            'actual_qty' => 'decimal:4',
            'shortage_qty' => 'decimal:4',
            'expired_or_damaged_qty' => 'decimal:4',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(FirstAidKitInspection::class, 'inspection_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
