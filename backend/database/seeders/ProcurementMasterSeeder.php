<?php

namespace Database\Seeders;

use App\Models\ProcurementMethod;
use App\Models\ProcurementType;
use App\Models\SelfManagedType;
use Illuminate\Database\Seeder;

class ProcurementMasterSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'barang', 'name' => 'Barang', 'description' => 'Pengadaan barang berwujud maupun tidak berwujud'],
            ['code' => 'pekerjaan_konstruksi', 'name' => 'Pekerjaan Konstruksi', 'description' => 'Keseluruhan atau sebagian kegiatan pembangunan/pemeliharaan bangunan'],
            ['code' => 'jasa_konsultansi', 'name' => 'Jasa Konsultansi', 'description' => 'Jasa layanan profesional yang membutuhkan keahlian tertentu'],
            ['code' => 'jasa_lainnya', 'name' => 'Jasa Lainnya', 'description' => 'Jasa non-konsultansi atau jasa yang membutuhkan peralatan/metodologi khusus'],
        ];

        foreach ($types as $type) {
            ProcurementType::updateOrCreate(['code' => $type['code']], $type + ['is_active' => true]);
        }

        $methods = [
            [
                'code' => 'e_purchasing',
                'name' => 'E-Purchasing',
                'procurement_way' => 'penyedia',
                'allowed_type_codes' => ['barang', 'pekerjaan_konstruksi', 'jasa_konsultansi', 'jasa_lainnya'],
                'description' => 'Tata cara pembelian barang/jasa melalui sistem katalog elektronik atau toko daring',
            ],
            [
                'code' => 'pengadaan_langsung',
                'name' => 'Pengadaan Langsung',
                'procurement_way' => 'penyedia',
                'allowed_type_codes' => ['barang', 'pekerjaan_konstruksi', 'jasa_konsultansi', 'jasa_lainnya'],
                'description' => 'Pemilihan langsung untuk paket bernilai paling banyak sesuai batas ketentuan Perpres',
            ],
            [
                'code' => 'penunjukan_langsung',
                'name' => 'Penunjukan Langsung',
                'procurement_way' => 'penyedia',
                'allowed_type_codes' => ['barang', 'pekerjaan_konstruksi', 'jasa_konsultansi', 'jasa_lainnya'],
                'description' => 'Pemilihan penyedia dalam keadaan tertentu yang memenuhi kriteria peraturan',
            ],
            [
                'code' => 'tender_cepat',
                'name' => 'Tender Cepat',
                'procurement_way' => 'penyedia',
                'allowed_type_codes' => ['barang', 'pekerjaan_konstruksi', 'jasa_lainnya'],
                'description' => 'Pemilihan penyedia dengan spesifikasi dan volume jelas menggunakan SIKaP',
            ],
            [
                'code' => 'tender',
                'name' => 'Tender',
                'procurement_way' => 'penyedia',
                'allowed_type_codes' => ['barang', 'pekerjaan_konstruksi', 'jasa_lainnya'],
                'description' => 'Metode pemilihan terbuka untuk Barang, Pekerjaan Konstruksi, dan Jasa Lainnya',
            ],
            [
                'code' => 'seleksi',
                'name' => 'Seleksi',
                'procurement_way' => 'penyedia',
                'allowed_type_codes' => ['jasa_konsultansi'],
                'description' => 'Metode pemilihan penyedia khusus Jasa Konsultansi',
            ],
            [
                'code' => 'swakelola',
                'name' => 'Swakelola',
                'procurement_way' => 'swakelola',
                'allowed_type_codes' => ['barang', 'pekerjaan_konstruksi', 'jasa_konsultansi', 'jasa_lainnya'],
                'description' => 'Pelaksanaan pengadaan secara mandiri melalui mekanisme Swakelola Tipe I–IV',
            ],
        ];

        foreach ($methods as $method) {
            ProcurementMethod::updateOrCreate(['code' => $method['code']], $method + ['is_active' => true]);
        }

        $selfManagedTypes = [
            ['code' => 'tipe_1', 'name' => 'Tipe I', 'description' => 'Direncanakan, dilaksanakan, dan diawasi oleh K/L/PD penanggung jawab anggaran'],
            ['code' => 'tipe_2', 'name' => 'Tipe II', 'description' => 'Direncanakan dan diawasi oleh penanggung jawab anggaran dan dilaksanakan oleh K/L/PD lain'],
            ['code' => 'tipe_3', 'name' => 'Tipe III', 'description' => 'Direncanakan dan diawasi oleh penanggung jawab anggaran dan dilaksanakan oleh Ormas'],
            ['code' => 'tipe_4', 'name' => 'Tipe IV', 'description' => 'Direncanakan sendiri/bersama dan dilaksanakan oleh Kelompok Masyarakat (Pokmas)'],
        ];

        foreach ($selfManagedTypes as $smt) {
            SelfManagedType::updateOrCreate(['code' => $smt['code']], $smt + ['is_active' => true]);
        }
    }
}
