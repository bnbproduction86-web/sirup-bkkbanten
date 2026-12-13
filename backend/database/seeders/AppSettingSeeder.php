<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use Illuminate\Database\Seeder;

class AppSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'key' => 'agency_name',
                'value' => 'Balai Kekarantinaan Kesehatan Kelas I Banten',
                'type' => 'string',
                'group' => 'identity',
                'label' => 'Nama Instansi',
                'description' => 'Nama resmi instansi yang ditampilkan pada header dan laporan',
            ],
            [
                'key' => 'satker_code',
                'value' => '415950',
                'type' => 'string',
                'group' => 'identity',
                'label' => 'Kode Satker',
                'description' => 'Kode Satuan Kerja resmi pada data RKA',
            ],
            [
                'key' => 'allow_multi_budget_per_package',
                'value' => 'true',
                'type' => 'boolean',
                'group' => 'budget',
                'label' => 'Izinkan Multi Sumber Anggaran per Paket',
                'description' => 'Mengizinkan satu paket RUP mengambil alokasi dari beberapa akun/item anggaran RKA',
            ],
            [
                'key' => 'max_upload_kb',
                'value' => '10240',
                'type' => 'integer',
                'group' => 'import',
                'label' => 'Batas Ukuran Upload Excel (KB)',
                'description' => 'Ukuran maksimal file Excel RKA yang dapat diunggah (dalam Kilobyte)',
            ],
            [
                'key' => 'sirup_lkpp_mode',
                'value' => 'manual_export',
                'type' => 'string',
                'group' => 'integration',
                'label' => 'Mode Integrasi SiRUP LKPP',
                'description' => 'Mode integrasi publikasi SiRUP LKPP (manual_export / api_ready)',
            ],
        ];

        foreach ($settings as $setting) {
            AppSetting::updateOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
