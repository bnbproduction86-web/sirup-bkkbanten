<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $query = ActivityLog::query()
            ->with('user:id,name,username')
            ->where(function ($q) use ($fyId, $request) {
                if ($request->boolean('all_years')) {
                    return;
                }
                $q->where('fiscal_year_id', $fyId)->orWhereNull('fiscal_year_id');
            });

        if ($module = $request->query('module')) {
            $query->where('module', $module);
        }

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }

        if ($search = $request->query('search')) {
            $query->where('description', 'like', "%{$search}%");
        }

        $logs = $query->orderByDesc('id')->paginate((int) $request->query('per_page', 20));

        return response()->json($logs);
    }
}
