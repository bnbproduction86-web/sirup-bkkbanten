<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\FiscalYear;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function fiscalYears(): JsonResponse
    {
        $years = FiscalYear::query()
            ->where('is_active', true)
            ->orderByDesc('year')
            ->get(['id', 'year', 'name', 'is_active', 'is_default', 'description']);

        return response()->json(['data' => $years]);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:60'],
            'password' => ['required', 'string', 'max:120'],
            'fiscal_year_id' => ['required', 'integer', 'exists:fiscal_years,id'],
        ]);

        $user = User::query()->where('username', $validated['username'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $this->auditLog->log(
                'auth',
                'login_failed',
                "Percobaan login gagal untuk username: {$validated['username']}",
                (int) $validated['fiscal_year_id'],
                $user?->id,
                User::class,
                $user?->id,
                ['username' => $validated['username']],
                $request
            );

            return response()->json([
                'message' => 'Username atau password tidak sesuai.',
            ], 401);
        }

        if (! $user->is_active) {
            $this->auditLog->log(
                'auth',
                'login_blocked_inactive',
                "Login ditolak karena akun tidak aktif: {$user->username}",
                (int) $validated['fiscal_year_id'],
                $user->id,
                User::class,
                $user->id,
                [],
                $request
            );

            return response()->json([
                'message' => 'Akun Anda sedang dinonaktifkan. Hubungi Superadmin.',
            ], 403);
        }

        $fiscalYear = FiscalYear::query()
            ->where('id', $validated['fiscal_year_id'])
            ->where('is_active', true)
            ->first();

        if (! $fiscalYear) {
            return response()->json([
                'message' => 'Tahun anggaran yang dipilih tidak aktif atau tidak ditemukan.',
            ], 403);
        }

        if (! $user->hasFiscalYearAccess($fiscalYear->id)) {
            $this->auditLog->log(
                'auth',
                'login_blocked_year_access',
                "Login ditolak karena pengguna {$user->username} tidak memiliki akses ke TA {$fiscalYear->year}",
                $fiscalYear->id,
                $user->id,
                FiscalYear::class,
                $fiscalYear->id,
                [],
                $request
            );

            return response()->json([
                'message' => "Akun Anda tidak memiliki hak akses untuk Tahun Anggaran {$fiscalYear->year}.",
            ], 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('sirup-auth', ["fy:{$fiscalYear->id}"])->plainTextToken;

        $this->auditLog->log(
            'auth',
            'login_success',
            "Pengguna {$user->name} ({$user->username}) berhasil login pada TA {$fiscalYear->year}",
            $fiscalYear->id,
            $user->id,
            User::class,
            $user->id,
            ['roles' => $user->getRoleNames()->values()],
            $request
        );

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'active_fiscal_year' => $fiscalYear,
            'user' => $this->formatUser($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $fiscalYear = $request->attributes->get('fiscal_year');

        return response()->json([
            'user' => $this->formatUser($user),
            'active_fiscal_year' => $fiscalYear,
            'agency' => [
                'name' => AppSetting::getValue('agency_name', config('sirup.agency_name')),
                'satker_code' => AppSetting::getValue('satker_code', config('sirup.satker_code')),
                'allow_multi_budget_per_package' => AppSetting::getValue('allow_multi_budget_per_package', true),
            ],
        ]);
    }

    public function switchYear(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fiscal_year_id' => ['required', 'integer', 'exists:fiscal_years,id'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $fiscalYear = FiscalYear::query()
            ->where('id', $validated['fiscal_year_id'])
            ->where('is_active', true)
            ->first();

        if (! $fiscalYear) {
            return response()->json(['message' => 'Tahun anggaran tidak aktif.'], 403);
        }

        if (! $user->hasFiscalYearAccess($fiscalYear->id)) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke tahun anggaran ini.'], 403);
        }

        $user->currentAccessToken()?->delete();
        $newToken = $user->createToken('sirup-auth', ["fy:{$fiscalYear->id}"])->plainTextToken;

        $this->auditLog->log(
            'auth',
            'switch_fiscal_year',
            "Pengguna {$user->username} beralih ke Tahun Anggaran {$fiscalYear->year}",
            $fiscalYear->id,
            $user->id,
            FiscalYear::class,
            $fiscalYear->id,
            [],
            $request
        );

        return response()->json([
            'message' => "Berhasil beralih ke Tahun Anggaran {$fiscalYear->year}.",
            'token' => $newToken,
            'active_fiscal_year' => $fiscalYear,
            'user' => $this->formatUser($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $fyId = $request->attributes->get('fiscal_year_id');

        $this->auditLog->log(
            'auth',
            'logout',
            "Pengguna {$user->username} logout dari sistem",
            $fyId,
            $user->id,
            User::class,
            $user->id,
            [],
            $request
        );

        $user->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logout berhasil.']);
    }

    private function formatUser(User $user): array
    {
        $user->loadMissing(['roles', 'fiscalYears' => fn ($q) => $q->where('is_active', true)->orderByDesc('year')]);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'nip' => $user->nip,
            'jabatan' => $user->jabatan,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'last_login_at' => $user->last_login_at,
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'accessible_fiscal_years' => $user->fiscalYears->map(fn (FiscalYear $fy) => [
                'id' => $fy->id,
                'year' => $fy->year,
                'name' => $fy->name,
                'is_default' => $fy->is_default,
            ])->values(),
        ];
    }
}
