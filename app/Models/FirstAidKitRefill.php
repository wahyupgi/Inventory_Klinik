<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FirstAidKitRefill extends Model
{
    protected $fillable = [
        'first_aid_kit_id',
        'goods_issue_id',
        'inspection_id',
        'refilled_at',
        'refilled_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'refilled_at' => 'date',
        ];
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(FirstAidKit::class, 'first_aid_kit_id');
    }

    public function goodsIssue(): BelongsTo
    {
        return $this->belongsTo(GoodsIssue::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(FirstAidKitInspection::class, 'inspection_id');
    }

    public function refiller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refilled_by');
    }
}
