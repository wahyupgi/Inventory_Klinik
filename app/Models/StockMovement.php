<?php

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'warehouse_id',
        'item_id',
        'batch_id',
        'movement_type',
        'reference_type',
        'reference_id',
        'reference_number',
        'qty_before',
        'qty_change',
        'qty_after',
        'unit_cost',
        'notes',
        'created_by',
        'moved_at',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => MovementType::class,
            'qty_before' => 'decimal:4',
            'qty_change' => 'decimal:4',
            'qty_after' => 'decimal:4',
            'unit_cost' => 'decimal:2',
            'moved_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Stock movements are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Stock movements are append-only and cannot be deleted.');
        });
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
