<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

class AuditLogService
{
    public function log(
        string $module,
        string $action,
        string $description,
        ?int $fiscalYearId = null,
        ?int $userId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $properties = [],
        ?Request $request = null
    ): ActivityLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return ActivityLog::create([
            'fiscal_year_id' => $fiscalYearId ?? ($req?->attributes->get('fiscal_year_id')),
            'user_id' => $userId ?? auth()->id(),
            'module' => $module,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'properties' => empty($properties) ? null : $properties,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
        ]);
    }
}
