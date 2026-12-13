<?php

namespace Database\Seeders;

use App\Models\FiscalYear;
use App\Models\User;
use App\Models\UserYearAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class InitialUserAndYearSeeder extends Seeder
{
    public function run(): void
    {
        $superadmin = User::updateOrCreate(
            ['username' => 'superadmin'],
            [
                'name' => 'Administrator SIRUP BKK Banten',
                'email' => 'superadmin@bkkbanten.go.id',
                'nip' => '198501012010011001',
                'jabatan' => 'Superadmin Sistem',
                'phone' => '0254-000001',
                'is_active' => true,
                'password' => Hash::make('Password123!'),
            ]
        );
        $superadmin->syncRoles(['Superadmin']);

        $timKerja = User::updateOrCreate(
            ['username' => 'timkerja'],
            [
                'name' => 'Staf Penyusun RUP (Tim Kerja)',
                'email' => 'timkerja@bkkbanten.go.id',
                'nip' => '199002022015031002',
                'jabatan' => 'Perencana Pengadaan / Tim Kerja',
                'phone' => '0254-000002',
                'is_active' => true,
                'password' => Hash::make('Password123!'),
            ]
        );
        $timKerja->syncRoles(['Tim Kerja']);

        $ppk = User::updateOrCreate(
            ['username' => 'ppk'],
            [
                'name' => 'Pejabat Pembuat Komitmen BKK Banten',
                'email' => 'ppk@bkkbanten.go.id',
                'nip' => '198203032008011003',
                'jabatan' => 'Pejabat Pembuat Komitmen (PPK)',
                'phone' => '0254-000003',
                'is_active' => true,
                'password' => Hash::make('Password123!'),
            ]
        );
        $ppk->syncRoles(['PPK']);

        $kpa = User::updateOrCreate(
            ['username' => 'kpa'],
            [
                'name' => 'Kepala BKK Kelas I Banten (KPA)',
                'email' => 'kpa@bkkbanten.go.id',
                'nip' => '197804042005011004',
                'jabatan' => 'Kuasa Pengguna Anggaran (KPA)',
                'phone' => '0254-000004',
                'is_active' => true,
                'password' => Hash::make('Password123!'),
            ]
        );
        $kpa->syncRoles(['KPA']);

        $fy2026 = FiscalYear::updateOrCreate(
            ['year' => 2026],
            [
                'name' => 'Tahun Anggaran 2026',
                'is_active' => true,
                'is_default' => false,
                'description' => 'Tahun Anggaran 2026 BKK Kelas I Banten',
                'created_by' => $superadmin->id,
            ]
        );

        $fy2027 = FiscalYear::updateOrCreate(
            ['year' => 2027],
            [
                'name' => 'Tahun Anggaran 2027',
                'is_active' => true,
                'is_default' => true,
                'description' => 'Tahun Anggaran 2027 BKK Kelas I Banten (Data RKAKL 2027)',
                'created_by' => $superadmin->id,
            ]
        );

        foreach ([$superadmin, $timKerja, $ppk, $kpa] as $user) {
            foreach ([$fy2026, $fy2027] as $fy) {
                UserYearAccess::firstOrCreate(
                    ['user_id' => $user->id, 'fiscal_year_id' => $fy->id],
                    ['granted_by' => $superadmin->id]
                );
            }
        }
    }
}
