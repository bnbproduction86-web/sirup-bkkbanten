<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SirupLkppExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    public function __construct(private readonly Collection $publications)
    {
    }

    public function headings(): array
    {
        return [
            'Kode Satker',
            'Tahun Anggaran',
            'Kode Paket Internal',
            'ID RUP LKPP',
            'Nama Paket',
            'Program',
            'Kegiatan',
            'KRO',
            'RO',
            'Komponen',
            'Subkomponen',
            'Kode Akun',
            'Sumber Dana',
            'Cara Pengadaan',
            'Jenis Pengadaan',
            'Metode Pemilihan',
            'Tipe Swakelola',
            'Pagu RUP',
            'Volume',
            'Satuan',
            'Spesifikasi',
            'Lokasi Pekerjaan',
            'Waktu Pemilihan',
            'Waktu Pelaksanaan',
            'Waktu Pemanfaatan',
            'Penggunaan Produk Dalam Negeri',
            'Nama PPK',
            'NIP PPK',
            'Nama KPA',
            'Status Integrasi',
        ];
    }

    public function collection(): Collection
    {
        return $this->publications->map(function ($pub) {
            $p = $pub->mapped_payload ?? [];

            return [
                $p['kode_satker'] ?? '',
                $p['tahun_anggaran'] ?? '',
                $p['kode_paket_internal'] ?? '',
                $pub->lkpp_rup_id ?? '',
                $p['nama_paket'] ?? '',
                $p['program'] ?? '',
                $p['kegiatan'] ?? '',
                $p['kro'] ?? '',
                $p['ro'] ?? '',
                $p['komponen'] ?? '',
                $p['subkomponen'] ?? '',
                $p['kode_akun'] ?? '',
                $p['sumber_dana'] ?? '',
                $p['cara_pengadaan'] ?? '',
                $p['jenis_pengadaan'] ?? '',
                $p['metode_pemilihan'] ?? '',
                $p['tipe_swakelola'] ?? '-',
                (float) ($p['pagu_rup'] ?? 0),
                (float) ($p['volume'] ?? 0),
                $p['satuan'] ?? '',
                $p['spesifikasi'] ?? '',
                $p['lokasi_pekerjaan'] ?? '',
                $p['jadwal_pemilihan'] ?? '',
                $p['jadwal_pelaksanaan'] ?? '',
                $p['jadwal_pemanfaatan'] ?? '',
                $p['penggunaan_pdn'] ?? 'Ya',
                $p['nama_ppk'] ?? '',
                $p['nip_ppk'] ?? '',
                $p['nama_kpa'] ?? '',
                $pub->integration_status,
            ];
        });
    }
}
