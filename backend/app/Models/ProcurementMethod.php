<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementMethod extends Model
{
    protected $fillable = [
        'code',
        'name',
        'procurement_way',
        'allowed_type_codes',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'allowed_type_codes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function rupPackages(): HasMany
    {
        return $this->hasMany(RupPackage::class);
    }
}
