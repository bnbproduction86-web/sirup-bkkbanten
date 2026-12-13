<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function index(): JsonResponse
    {
        $settings = AppSetting::query()->orderBy('group')->orderBy('id')->get();

        return response()->json(['data' => $settings]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', 'string', 'exists:app_settings,key'],
            'settings.*.value' => ['nullable', 'string', 'max:2000'],
        ]);

        foreach ($validated['settings'] as $item) {
            AppSetting::query()
                ->where('key', $item['key'])
                ->update(['value' => $item['value'] ?? '']);
        }

        $this->auditLog->log(
            'settings',
            'updated',
            'Memperbarui pengaturan aplikasi',
            $request->attributes->get('fiscal_year_id'),
            $request->user()->id,
            null,
            null,
            ['keys' => collect($validated['settings'])->pluck('key')->all()],
            $request
        );

        return response()->json([
            'message' => 'Pengaturan aplikasi berhasil disimpan.',
            'data' => AppSetting::query()->orderBy('group')->orderBy('id')->get(),
        ]);
    }
}
