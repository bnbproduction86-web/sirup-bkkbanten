<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RupPackage extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED_TO_PPK = 'submitted_to_ppk';
    public const STATUS_REVISION_PPK = 'revision_ppk';
    public const STATUS_APPROVED_PPK = 'approved_ppk';
    public const STATUS_SUBMITTED_TO_KPA = 'submitted_to_kpa';
    public const STATUS_REVISION_KPA = 'revision_kpa';
    public const STATUS_APPROVED_KPA = 'approved_kpa';
    public const STATUS_READY_FOR_PUBLICATION = 'ready_for_publication';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_SUBMITTED_TO_PPK => 'Diajukan ke PPK',
        self::STATUS_REVISION_PPK => 'Revisi PPK',
        self::STATUS_APPROVED_PPK => 'Disetujui PPK',
        self::STATUS_SUBMITTED_TO_KPA => 'Diajukan ke KPA',
        self::STATUS_REVISION_KPA => 'Revisi KPA',
        self::STATUS_APPROVED_KPA => 'Disetujui KPA',
        self::STATUS_READY_FOR_PUBLICATION => 'Siap Publikasi',
    ];

    public const EDITABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REVISION_PPK,
        self::STATUS_REVISION_KPA,
    ];

    protected $fillable = [
        'fiscal_year_id',
        'package_code',
        'name',
        'program_code',
        'activity_code',
        'kro_code',
        'ro_code',
        'component_code',
        'subcomponent_code',
        'account_code',
        'source_of_fund',
        'procurement_way',
        'procurement_type_id',
        'procurement_method_id',
        'self_managed_type_id',
        'total_pagu',
        'volume',
        'unit',
        'specification',
        'location',
        'selection_schedule',
        'selection_start_date',
        'selection_end_date',
        'execution_schedule',
        'execution_start_date',
        'execution_end_date',
        'utilization_schedule',
        'utilization_start_date',
        'utilization_end_date',
        'domestic_product_usage',
        'ppk_user_id',
        'kpa_user_id',
        'created_by',
        'updated_by',
        'status',
        'notes',
        'revision_note',
        'submitted_at',
        'approved_ppk_at',
        'approved_kpa_at',
    ];

    protected function casts(): array
    {
        return [
            'total_pagu' => 'decimal:2',
            'volume' => 'decimal:2',
            'selection_start_date' => 'date:Y-m-d',
            'selection_end_date' => 'date:Y-m-d',
            'execution_start_date' => 'date:Y-m-d',
            'execution_end_date' => 'date:Y-m-d',
            'utilization_start_date' => 'date:Y-m-d',
            'utilization_end_date' => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'approved_ppk_at' => 'datetime',
            'approved_kpa_at' => 'datetime',
        ];
    }

    public function isEditableByTeam(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function procurementType(): BelongsTo
    {
        return $this->belongsTo(ProcurementType::class);
    }

    public function procurementMethod(): BelongsTo
    {
        return $this->belongsTo(ProcurementMethod::class);
    }

    public function selfManagedType(): BelongsTo
    {
        return $this->belongsTo(SelfManagedType::class);
    }

    public function ppkUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ppk_user_id');
    }

    public function kpaUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kpa_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(RupPackageBudget::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(RupApproval::class)->orderByDesc('acted_at')->orderByDesc('id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(RupHistory::class)->orderByDesc('version');
    }

    public function publication(): HasOne
    {
        return $this->hasOne(RupPublication::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
