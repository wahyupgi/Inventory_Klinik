<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FirstAidKitItem extends Model
{
    protected $fillable = [
        'first_aid_kit_id',
        'item_id',
        'standard_qty',
        'current_qty',
        'nearest_expiry_date',
    ];

    protected function casts(): array
    {
        return [
            'standard_qty' => 'decimal:4',
            'current_qty' => 'decimal:4',
            'nearest_expiry_date' => 'date',
        ];
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(FirstAidKit::class, 'first_aid_kit_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
