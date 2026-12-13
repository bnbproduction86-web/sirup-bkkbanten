<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FiscalYear;
use App\Models\User;
use App\Models\UserYearAccess;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FiscalYearController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $years = FiscalYear::query()
            ->withCount(['rkaItems', 'budgetAccounts', 'rupPackages', 'userAccesses'])
            ->orderByDesc('year')
            ->get();

        return response()->json(['data' => $years]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100', 'unique:fiscal_years,year'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $fiscalYear = DB::transaction(function () use ($validated, $request) {
            if (! empty($validated['is_default'])) {
                FiscalYear::query()->update(['is_default' => false]);
            }

            $fy = FiscalYear::create([
                'year' => $validated['year'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
                'is_default' => $validated['is_default'] ?? false,
                'created_by' => $request->user()->id,
            ]);

            $userIds = collect($validated['user_ids'] ?? [])->push($request->user()->id)->unique();
            foreach ($userIds as $uid) {
                UserYearAccess::firstOrCreate(
                    ['user_id' => $uid, 'fiscal_year_id' => $fy->id],
                    ['granted_by' => $request->user()->id]
                );
            }

            return $fy;
        });

        $this->auditLog->log(
            'fiscal_years',
            'created',
            "Membuat Tahun Anggaran {$fiscalYear->year} ({$fiscalYear->name})",
            $fiscalYear->id,
            $request->user()->id,
            FiscalYear::class,
            $fiscalYear->id,
            $validated,
            $request
        );

        return response()->json([
            'message' => 'Tahun anggaran berhasil dibuat.',
            'data' => $fiscalYear,
        ], 201);
    }

    public function update(Request $request, FiscalYear $fiscalYear): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2020', 'max:2100', 'unique:fiscal_years,year,' . $fiscalYear->id],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ]);

        DB::transaction(function () use ($fiscalYear, $validated) {
            if (! empty($validated['is_default'])) {
                FiscalYear::query()->where('id', '!=', $fiscalYear->id)->update(['is_default' => false]);
            }
            $fiscalYear->update($validated);
        });

        $this->auditLog->log(
            'fiscal_years',
            'updated',
            "Memperbarui Tahun Anggaran {$fiscalYear->year}",
            $fiscalYear->id,
            $request->user()->id,
            FiscalYear::class,
            $fiscalYear->id,
            $validated,
            $request
        );

        return response()->json([
            'message' => 'Tahun anggaran berhasil diperbarui.',
            'data' => $fiscalYear->fresh(),
        ]);
    }

    public function toggleActive(Request $request, FiscalYear $fiscalYear): JsonResponse
    {
        if ($fiscalYear->is_default && $fiscalYear->is_active) {
            return response()->json([
                'message' => 'Tahun anggaran default tidak dapat dinonaktifkan sebelum default dipindahkan ke tahun lain.',
            ], 422);
        }

        $fiscalYear->update(['is_active' => ! $fiscalYear->is_active]);

        $this->auditLog->log(
            'fiscal_years',
            'toggle_active',
            "Mengubah status aktif TA {$fiscalYear->year} menjadi " . ($fiscalYear->is_active ? 'Aktif' : 'Nonaktif'),
            $fiscalYear->id,
            $request->user()->id,
            FiscalYear::class,
            $fiscalYear->id,
            [],
            $request
        );

        return response()->json([
            'message' => 'Status tahun anggaran berhasil diperbarui.',
            'data' => $fiscalYear,
        ]);
    }

    public function setDefault(Request $request, FiscalYear $fiscalYear): JsonResponse
    {
        if (! $fiscalYear->is_active) {
            return response()->json([
                'message' => 'Hanya tahun anggaran aktif yang dapat dijadikan default.',
            ], 422);
        }

        DB::transaction(function () use ($fiscalYear) {
            FiscalYear::query()->update(['is_default' => false]);
            $fiscalYear->update(['is_default' => true]);
        });

        $this->auditLog->log(
            'fiscal_years',
            'set_default',
            "Menetapkan TA {$fiscalYear->year} sebagai tahun anggaran default",
            $fiscalYear->id,
            $request->user()->id,
            FiscalYear::class,
            $fiscalYear->id,
            [],
            $request
        );

        return response()->json([
            'message' => "Tahun Anggaran {$fiscalYear->year} ditetapkan sebagai default.",
            'data' => $fiscalYear->fresh(),
        ]);
    }

    public function users(FiscalYear $fiscalYear): JsonResponse
    {
        $assignedIds = $fiscalYear->userAccesses()->pluck('user_id')->all();
        $users = User::query()->with('roles:id,name')->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'jabatan' => $u->jabatan,
            'is_active' => $u->is_active,
            'roles' => $u->getRoleNames(),
            'has_access' => in_array($u->id, $assignedIds, true),
        ]);

        return response()->json([
            'fiscal_year' => $fiscalYear,
            'data' => $users,
        ]);
    }

    public function syncUsers(Request $request, FiscalYear $fiscalYear): JsonResponse
    {
        $validated = $request->validate([
            'user_ids' => ['required', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        DB::transaction(function () use ($fiscalYear, $validated, $request) {
            UserYearAccess::query()->where('fiscal_year_id', $fiscalYear->id)->delete();
            foreach (array_unique($validated['user_ids']) as $uid) {
                UserYearAccess::create([
                    'user_id' => $uid,
                    'fiscal_year_id' => $fiscalYear->id,
                    'granted_by' => $request->user()->id,
                ]);
            }
        });

        $this->auditLog->log(
            'fiscal_years',
            'sync_users',
            "Memperbarui hak akses pengguna untuk TA {$fiscalYear->year}",
            $fiscalYear->id,
            $request->user()->id,
            FiscalYear::class,
            $fiscalYear->id,
            ['user_ids' => $validated['user_ids']],
            $request
        );

        return response()->json(['message' => 'Akses pengguna untuk tahun anggaran berhasil diperbarui.']);
    }
}
