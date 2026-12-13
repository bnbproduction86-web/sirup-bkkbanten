<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BudgetAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'fiscal_year_id',
        'rka_item_id',
        'program_code',
        'activity_code',
        'kro_code',
        'ro_code',
        'component_code',
        'subcomponent_code',
        'account_code',
        'source_of_fund_code',
        'item_code',
        'description',
        'volume',
        'unit',
        'unit_price',
        'pagu_amount',
        'allocated_amount',
        'remaining_amount',
        'is_active',
        'packaging_mode',
    ];

    protected function casts(): array
    {
        return [
            'volume' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'pagu_amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function rkaItem(): BelongsTo
    {
        return $this->belongsTo(RkaItem::class);
    }

    public function packageBudgets(): HasMany
    {
        return $this->hasMany(RupPackageBudget::class);
    }
}
