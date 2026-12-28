<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PatientVisit extends Model
{
    protected $fillable = [
        'visit_number',
        'visit_date',
        'check_in_time',
        'check_out_time',
        'employee_name',
        'employee_id_number',
        'department',
        'complaint',
        'treatment_notes',
        'goods_issue_id',
        'handled_by',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PatientVisitItem::class);
    }

    public function goodsIssue(): BelongsTo
    {
        return $this->belongsTo(GoodsIssue::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
