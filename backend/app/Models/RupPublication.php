<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RupPublication extends Model
{
    public const STATUS_NOT_SYNCED = 'not_synced';
    public const STATUS_READY_TO_EXPORT = 'ready_to_export';
    public const STATUS_EXPORTED = 'exported';
    public const STATUS_PUBLISHED_MANUAL = 'published_manual';
    public const STATUS_SYNC_FAILED = 'sync_failed';

    protected $fillable = [
        'rup_package_id',
        'fiscal_year_id',
        'batch_code',
        'lkpp_rup_id',
        'integration_status',
        'is_complete',
        'validation_errors',
        'mapped_payload',
        'exported_by',
        'exported_at',
        'published_at',
        'sync_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_complete' => 'boolean',
            'validation_errors' => 'array',
            'mapped_payload' => 'array',
            'exported_at' => 'datetime',
            'published_at' => 'datetime',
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

    public function exportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exported_by');
    }
}
