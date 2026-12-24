<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = [
        'warehouse_id',
        'item_id',
        'batch_id',
        'balance_key',
        'qty_on_hand',
        'avg_unit_cost',
        'last_movement_at',
    ];

    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'decimal:4',
            'avg_unit_cost' => 'decimal:2',
            'last_movement_at' => 'datetime',
        ];
    }

    public static function makeKey(int $warehouseId, int $itemId, ?int $batchId): string
    {
        return sprintf('%d:%d:%s', $warehouseId, $itemId, $batchId ?? 'none');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }
}
