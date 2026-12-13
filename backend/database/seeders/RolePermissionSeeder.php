<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'users.manage',
            'roles.manage',
            'fiscal_years.manage',
            'rka.import',
            'rka.rollback',
            'rka.view',
            'budget.view',
            'budget.export',
            'rup.view',
            'rup.create',
            'rup.update',
            'rup.submit',
            'rup.approve_ppk',
            'rup.revise_ppk',
            'rup.approve_kpa',
            'rup.revise_kpa',
            'rup.monitor',
            'reports.view',
            'reports.export',
            'sirup_lkpp.manage',
            'settings.manage',
            'audit_logs.view',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $superadmin = Role::firstOrCreate(['name' => 'Superadmin', 'guard_name' => 'web']);
        $superadmin->syncPermissions($permissions);

        $timKerja = Role::firstOrCreate(['name' => 'Tim Kerja', 'guard_name' => 'web']);
        $timKerja->syncPermissions([
            'dashboard.view',
            'rka.view',
            'budget.view',
            'budget.export',
            'rup.view',
            'rup.create',
            'rup.update',
            'rup.submit',
            'rup.monitor',
            'reports.view',
        ]);

        $ppk = Role::firstOrCreate(['name' => 'PPK', 'guard_name' => 'web']);
        $ppk->syncPermissions([
            'dashboard.view',
            'rka.view',
            'budget.view',
            'rup.view',
            'rup.approve_ppk',
            'rup.revise_ppk',
            'rup.monitor',
            'reports.view',
            'reports.export',
        ]);

        $kpa = Role::firstOrCreate(['name' => 'KPA', 'guard_name' => 'web']);
        $kpa->syncPermissions([
            'dashboard.view',
            'rka.view',
            'budget.view',
            'rup.view',
            'rup.approve_kpa',
            'rup.revise_kpa',
            'rup.monitor',
            'reports.view',
            'reports.export',
            'sirup_lkpp.manage',
        ]);
    }
}
