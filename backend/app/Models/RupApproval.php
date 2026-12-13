<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RupApproval extends Model
{
    protected $fillable = [
        'rup_package_id',
        'fiscal_year_id',
        'user_id',
        'role_name',
        'action',
        'from_status',
        'to_status',
        'notes',
        'acted_at',
    ];

    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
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
