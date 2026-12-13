<?php

namespace App\Exports;

use App\Models\RkaImport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class RkaImportResultExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    public function __construct(private readonly RkaImport $import)
    {
    }

    public function headings(): array
    {
        return [
            'Baris Excel',
            'Status Validasi',
            'Pesan Kesalahan',
            'Tahun',
            'Satker',
            'Program',
            'Kegiatan',
            'KRO',
            'RO',
            'Komponen',
            'Subkomponen',
            'Akun',
            'Sumber Dana',
            'Kode Item',
            'Uraian Rincian',
            'Total Volume',
            'Satuan',
            'Harga Satuan',
            'Jumlah Anggaran',
        ];
    }

    public function collection(): Collection
    {
        return $this->import->details()->orderBy('row_number')->get()->map(function ($detail) {
            $raw = $detail->raw_data ?? [];

            return [
                $detail->row_number,
                strtoupper($detail->status),
                implode('; ', $detail->error_messages ?? []),
                $raw['thang'] ?? '',
                $raw['kdsatker'] ?? '',
                $raw['kdprog'] ?? '',
                $raw['kdkeg'] ?? '',
                $raw['kdkro'] ?? '',
                $raw['kdro'] ?? '',
                $raw['kdkomponen'] ?? '',
                trim((string) ($raw['kdsubkomponen'] ?? '')),
                $raw['kdakun'] ?? '',
                $raw['kdsd'] ?? '',
                $raw['kditem'] ?? '',
                $raw['rincian'] ?? '',
                (float) ($raw['totvol'] ?? 0),
                $raw['satuan'] ?? '',
                (float) ($raw['hrgsat'] ?? 0),
                (float) ($raw['jmlang'] ?? 0),
            ];
        });
    }
}
