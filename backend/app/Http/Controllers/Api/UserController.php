<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserYearAccess;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with(['roles:id,name', 'fiscalYears:id,year,name']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        if ($role = $request->query('role')) {
            $query->role($role);
        }

        $users = $query->orderBy('name')->paginate((int) $request->query('per_page', 15));

        return response()->json($users);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:60', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'nip' => ['nullable', 'string', 'max:30'],
            'jabatan' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['boolean'],
            'password' => ['required', Password::min(8)],
            'role' => ['required', 'string', 'exists:roles,name'],
            'fiscal_year_ids' => ['required', 'array', 'min:1'],
            'fiscal_year_ids.*' => ['integer', 'exists:fiscal_years,id'],
        ]);

        $user = DB::transaction(function () use ($validated, $request) {
            $u = User::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'nip' => $validated['nip'] ?? null,
                'jabatan' => $validated['jabatan'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
                'password' => Hash::make($validated['password']),
            ]);

            $u->syncRoles([$validated['role']]);

            foreach (array_unique($validated['fiscal_year_ids']) as $fyId) {
                UserYearAccess::firstOrCreate(
                    ['user_id' => $u->id, 'fiscal_year_id' => $fyId],
                    ['granted_by' => $request->user()->id]
                );
            }

            return $u->load(['roles:id,name', 'fiscalYears:id,year,name']);
        });

        $this->auditLog->log(
            'users',
            'created',
            "Membuat akun pengguna {$user->name} ({$user->username}) dengan role {$validated['role']}",
            $request->attributes->get('fiscal_year_id'),
            $request->user()->id,
            User::class,
            $user->id,
            ['role' => $validated['role'], 'fiscal_year_ids' => $validated['fiscal_year_ids']],
            $request
        );

        return response()->json([
            'message' => 'Pengguna berhasil dibuat.',
            'data' => $user,
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'nip' => ['nullable', 'string', 'max:30'],
            'jabatan' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['boolean'],
            'password' => ['nullable', Password::min(8)],
            'role' => ['required', 'string', 'exists:roles,name'],
            'fiscal_year_ids' => ['required', 'array', 'min:1'],
            'fiscal_year_ids.*' => ['integer', 'exists:fiscal_years,id'],
        ]);

        DB::transaction(function () use ($user, $validated, $request) {
            $payload = [
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'nip' => $validated['nip'] ?? null,
                'jabatan' => $validated['jabatan'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'is_active' => $validated['is_active'] ?? $user->is_active,
            ];

            if (! empty($validated['password'])) {
                $payload['password'] = Hash::make($validated['password']);
            }

            $user->update($payload);
            $user->syncRoles([$validated['role']]);

            UserYearAccess::query()->where('user_id', $user->id)->delete();
            foreach (array_unique($validated['fiscal_year_ids']) as $fyId) {
                UserYearAccess::create([
                    'user_id' => $user->id,
                    'fiscal_year_id' => $fyId,
                    'granted_by' => $request->user()->id,
                ]);
            }
        });

        $this->auditLog->log(
            'users',
            'updated',
            "Memperbarui akun pengguna {$user->username}",
            $request->attributes->get('fiscal_year_id'),
            $request->user()->id,
            User::class,
            $user->id,
            ['role' => $validated['role'], 'fiscal_year_ids' => $validated['fiscal_year_ids']],
            $request
        );

        return response()->json([
            'message' => 'Data pengguna berhasil diperbarui.',
            'data' => $user->fresh()->load(['roles:id,name', 'fiscalYears:id,year,name']),
        ]);
    }

    public function toggleActive(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'], 422);
        }

        $user->update(['is_active' => ! $user->is_active]);

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        $this->auditLog->log(
            'users',
            'toggle_active',
            "Mengubah status aktif pengguna {$user->username} menjadi " . ($user->is_active ? 'Aktif' : 'Nonaktif'),
            $request->attributes->get('fiscal_year_id'),
            $request->user()->id,
            User::class,
            $user->id,
            [],
            $request
        );

        return response()->json([
            'message' => 'Status akun berhasil diubah.',
            'data' => $user,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Anda tidak dapat menghapus akun Anda sendiri.'], 422);
        }

        $user->tokens()->delete();
        $user->delete();

        $this->auditLog->log(
            'users',
            'deleted',
            "Menghapus akun pengguna {$user->username}",
            $request->attributes->get('fiscal_year_id'),
            $request->user()->id,
            User::class,
            $user->id,
            [],
            $request
        );

        return response()->json(['message' => 'Pengguna berhasil dihapus.']);
    }

    public function ppkOptions(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $ppks = User::query()
            ->role('PPK')
            ->where('is_active', true)
            ->whereHas('yearAccesses', fn ($q) => $q->where('fiscal_year_id', $fyId))
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'jabatan']);

        return response()->json(['data' => $ppks]);
    }
}
