<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RupHistory extends Model
{
    protected $fillable = [
        'rup_package_id',
        'fiscal_year_id',
        'user_id',
        'version',
        'change_type',
        'snapshot_before',
        'snapshot_after',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'snapshot_before' => 'array',
            'snapshot_after' => 'array',
        ];
    }

    public function rupPackage(): BelongsTo
    {
        return $this->belongsTo(RupPackage::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
