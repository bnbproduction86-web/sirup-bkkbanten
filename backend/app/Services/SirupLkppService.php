<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\RupPackage;
use App\Models\RupPublication;

class SirupLkppService
{
    public function preparePackage(RupPackage $package): RupPublication
    {
        $package->loadMissing([
            'fiscalYear',
            'procurementType',
            'procurementMethod',
            'selfManagedType',
            'ppkUser',
            'kpaUser',
        ]);

        $satkerCode = AppSetting::getValue('satker_code', config('sirup.satker_code', '415950'));
        $agencyName = AppSetting::getValue('agency_name', config('sirup.agency_name'));

        $payload = [
            'kode_satker' => $satkerCode,
            'nama_satker' => $agencyName,
            'tahun_anggaran' => $package->fiscalYear?->year,
            'kode_paket_internal' => $package->package_code,
            'nama_paket' => $package->name,
            'program' => $package->program_code,
            'kegiatan' => $package->activity_code,
            'kro' => $package->kro_code,
            'ro' => $package->ro_code,
            'komponen' => $package->component_code,
            'subkomponen' => $package->subcomponent_code,
            'kode_akun' => $package->account_code,
            'sumber_dana' => $package->source_of_fund,
            'cara_pengadaan' => strtoupper($package->procurement_way),
            'jenis_pengadaan' => $package->procurementType?->name,
            'metode_pemilihan' => $package->procurementMethod?->name,
            'tipe_swakelola' => $package->selfManagedType?->name,
            'pagu_rup' => (float) $package->total_pagu,
            'volume' => (float) $package->volume,
            'satuan' => $package->unit,
            'spesifikasi' => $package->specification,
            'lokasi_pekerjaan' => $package->location,
            'jadwal_pemilihan' => $package->selection_schedule,
            'jadwal_pelaksanaan' => $package->execution_schedule,
            'jadwal_pemanfaatan' => $package->utilization_schedule,
            'penggunaan_pdn' => ($package->domestic_product_usage ?? 'ya') === 'ya' ? 'Ya' : 'Tidak',
            'nama_ppk' => $package->ppkUser?->name,
            'nip_ppk' => $package->ppkUser?->nip,
            'nama_kpa' => $package->kpaUser?->name,
        ];

        $errors = $this->validatePayload($package, $payload);
        $isComplete = empty($errors);

        $existing = RupPublication::query()->where('rup_package_id', $package->id)->first();
        $nextStatus = $existing?->integration_status;
        if (! in_array($nextStatus, [RupPublication::STATUS_EXPORTED, RupPublication::STATUS_PUBLISHED_MANUAL], true)) {
            $nextStatus = $isComplete ? RupPublication::STATUS_READY_TO_EXPORT : RupPublication::STATUS_NOT_SYNCED;
        }

        return RupPublication::updateOrCreate(
            ['rup_package_id' => $package->id],
            [
                'fiscal_year_id' => $package->fiscal_year_id,
                'integration_status' => $nextStatus,
                'is_complete' => $isComplete,
                'validation_errors' => $errors,
                'mapped_payload' => $payload,
            ]
        );
    }

    private function validatePayload(RupPackage $package, array $payload): array
    {
        $errors = [];

        if ($package->status !== RupPackage::STATUS_READY_FOR_PUBLICATION) {
            $errors[] = 'Paket belum disetujui KPA.';
        }

        $required = [
            'nama_paket' => 'Nama paket',
            'program' => 'Kode program',
            'kegiatan' => 'Kode kegiatan',
            'kode_akun' => 'Kode akun',
            'jenis_pengadaan' => 'Jenis pengadaan',
            'metode_pemilihan' => 'Metode pemilihan',
            'spesifikasi' => 'Spesifikasi pekerjaan',
            'lokasi_pekerjaan' => 'Lokasi pekerjaan',
            'jadwal_pemilihan' => 'Waktu pemilihan',
            'jadwal_pelaksanaan' => 'Waktu pelaksanaan',
            'nama_ppk' => 'Identitas PPK',
        ];

        foreach ($required as $key => $label) {
            if (empty($payload[$key])) {
                $errors[] = "{$label} belum diisi.";
            }
        }

        if ((float) $payload['pagu_rup'] <= 0) {
            $errors[] = 'Pagu paket harus lebih besar dari 0.';
        }

        if ($package->procurement_way === 'swakelola' && empty($payload['tipe_swakelola'])) {
            $errors[] = 'Tipe swakelola belum dipilih.';
        }

        return $errors;
    }
}
