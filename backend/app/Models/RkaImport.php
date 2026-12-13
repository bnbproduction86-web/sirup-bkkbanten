<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RkaImport extends Model
{
    protected $fillable = [
        'fiscal_year_id',
        'user_id',
        'import_code',
        'filename',
        'stored_path',
        'sheet_name',
        'file_size',
        'file_hash',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'duplicate_rows',
        'total_amount',
        'status',
        'validation_summary',
        'notes',
        'committed_at',
        'rolled_back_at',
        'rolled_back_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'total_amount' => 'decimal:2',
            'validation_summary' => 'array',
            'committed_at' => 'datetime',
            'rolled_back_at' => 'datetime',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rolledBackBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rolled_back_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(RkaImportDetail::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RkaItem::class);
    }
}
