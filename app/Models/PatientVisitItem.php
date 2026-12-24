<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientVisitItem extends Model
{
    protected $fillable = [
        'patient_visit_id',
        'item_id',
        'input_unit_id',
        'input_qty',
        'conversion_factor',
        'qty',
        'dosage_notes',
    ];

    protected function casts(): array
    {
        return [
            'input_qty' => 'decimal:4',
            'conversion_factor' => 'decimal:4',
            'qty' => 'decimal:4',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function inputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'input_unit_id');
    }
}
