<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RkaImportDetail extends Model
{
    protected $fillable = [
        'rka_import_id',
        'row_number',
        'row_hash',
        'status',
        'error_messages',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'error_messages' => 'array',
            'raw_data' => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(RkaImport::class, 'rka_import_id');
    }
}
