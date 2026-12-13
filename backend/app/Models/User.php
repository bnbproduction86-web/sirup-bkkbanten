<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $guard_name = 'web';

    protected $fillable = [
        'name',
        'username',
        'email',
        'nip',
        'jabatan',
        'phone',
        'is_active',
        'last_login_at',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function fiscalYears(): BelongsToMany
    {
        return $this->belongsToMany(FiscalYear::class, 'user_year_access', 'user_id', 'fiscal_year_id')
            ->withPivot(['granted_by'])
            ->withTimestamps();
    }

    public function yearAccesses(): HasMany
    {
        return $this->hasMany(UserYearAccess::class);
    }

    public function hasFiscalYearAccess(int $fiscalYearId): bool
    {
        return $this->yearAccesses()->where('fiscal_year_id', $fiscalYearId)->exists();
    }

    public function rkaImports(): HasMany
    {
        return $this->hasMany(RkaImport::class);
    }

    public function createdPackages(): HasMany
    {
        return $this->hasMany(RupPackage::class, 'created_by');
    }

    public function ppkPackages(): HasMany
    {
        return $this->hasMany(RupPackage::class, 'ppk_user_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(RupApproval::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
