<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\IssueType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsIssue extends Model
{
    protected $fillable = [
        'issue_number',
        'warehouse_id',
        'first_aid_kit_id',
        'issue_date',
        'issue_type',
        'recipient_unit',
        'reference_code',
        'status',
        'idempotency_key',
        'reversed_from_id',
        'reversal_reason',
        'notes',
        'created_by',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'issue_type' => IssueType::class,
            'status' => DocumentStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function firstAidKit(): BelongsTo
    {
        return $this->belongsTo(FirstAidKit::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsIssueItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_from_id');
    }

    public function patientVisit(): HasOne
    {
        return $this->hasOne(PatientVisit::class);
    }
}
