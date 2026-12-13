<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RupPackageBudget extends Model
{
    protected $fillable = [
        'rup_package_id',
        'budget_account_id',
        'fiscal_year_id',
        'allocated_amount',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'allocated_amount' => 'decimal:2',
        ];
    }

    public function rupPackage(): BelongsTo
    {
        return $this->belongsTo(RupPackage::class);
    }

    public function budgetAccount(): BelongsTo
    {
        return $this->belongsTo(BudgetAccount::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }
}
