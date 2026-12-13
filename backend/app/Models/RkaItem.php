<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class RkaItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'fiscal_year_id',
        'rka_import_id',
        'row_number',
        'is_header',
        'row_hash',
        'thang', 'kdsatker', 'kdkl', 'kdes', 'kdprog', 'kdkeg', 'kdkro', 'kdro',
        'kdkomponen', 'kdsubkomponen', 'kdakun', 'kdsd',
        'header1', 'header2', 'header3', 'header4', 'header5', 'header6',
        'kditem', 'rincian',
        'vol1', 'sat1', 'vol2', 'sat2', 'vol3', 'sat3', 'vol4', 'sat4',
        'totvol', 'satuan', 'hrgsat', 'jmlang',
        'pok1', 'pok2', 'pok3', 'pok4', 'pok5', 'pok6',
        'pok7', 'pok8', 'pok9', 'pok10', 'pok11', 'pok12',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'is_header' => 'boolean',
            'vol1' => 'decimal:2',
            'vol2' => 'decimal:2',
            'vol3' => 'decimal:2',
            'vol4' => 'decimal:2',
            'totvol' => 'decimal:2',
            'hrgsat' => 'decimal:2',
            'jmlang' => 'decimal:2',
            'pok1' => 'decimal:2',
            'pok2' => 'decimal:2',
            'pok3' => 'decimal:2',
            'pok4' => 'decimal:2',
            'pok5' => 'decimal:2',
            'pok6' => 'decimal:2',
            'pok7' => 'decimal:2',
            'pok8' => 'decimal:2',
            'pok9' => 'decimal:2',
            'pok10' => 'decimal:2',
            'pok11' => 'decimal:2',
            'pok12' => 'decimal:2',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function rkaImport(): BelongsTo
    {
        return $this->belongsTo(RkaImport::class);
    }

    public function budgetAccount(): HasOne
    {
        return $this->hasOne(BudgetAccount::class);
    }
}
