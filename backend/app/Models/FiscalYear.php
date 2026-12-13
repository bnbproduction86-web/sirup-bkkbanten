<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FiscalYear extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'year',
        'name',
        'is_active',
        'is_default',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_year_access', 'fiscal_year_id', 'user_id')
            ->withPivot(['granted_by'])
            ->withTimestamps();
    }

    public function userAccesses(): HasMany
    {
        return $this->hasMany(UserYearAccess::class);
    }

    public function rkaImports(): HasMany
    {
        return $this->hasMany(RkaImport::class);
    }

    public function rkaItems(): HasMany
    {
        return $this->hasMany(RkaItem::class);
    }

    public function budgetAccounts(): HasMany
    {
        return $this->hasMany(BudgetAccount::class);
    }

    public function rupPackages(): HasMany
    {
        return $this->hasMany(RupPackage::class);
    }
}
