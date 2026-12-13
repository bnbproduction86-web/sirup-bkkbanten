<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function index(): JsonResponse
    {
        $roles = Role::query()->with('permissions:id,name')->orderBy('id')->get();
        $permissions = Permission::query()->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        if ($role->name === 'Superadmin' && ! in_array('roles.manage', $validated['permissions'], true)) {
            return response()->json([
                'message' => 'Role Superadmin wajib mempertahankan permission roles.manage.',
            ], 422);
        }

        $role->syncPermissions($validated['permissions']);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->auditLog->log(
            'roles',
            'sync_permissions',
            "Memperbarui daftar permission untuk role {$role->name}",
            $request->attributes->get('fiscal_year_id'),
            $request->user()->id,
            Role::class,
            $role->id,
            ['permissions' => $validated['permissions']],
            $request
        );

        return response()->json([
            'message' => "Permission role {$role->name} berhasil diperbarui.",
            'data' => $role->load('permissions:id,name'),
        ]);
    }
}
