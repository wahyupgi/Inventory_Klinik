<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsIssueItem extends Model
{
    protected $fillable = [
        'goods_issue_id',
        'item_id',
        'batch_id',
        'input_unit_id',
        'input_qty',
        'conversion_factor',
        'base_qty',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'input_qty' => 'decimal:4',
            'conversion_factor' => 'decimal:4',
            'base_qty' => 'decimal:4',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function goodsIssue(): BelongsTo
    {
        return $this->belongsTo(GoodsIssue::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function inputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'input_unit_id');
    }
}
