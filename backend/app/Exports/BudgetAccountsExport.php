<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class BudgetAccountsExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    public function __construct(private readonly Collection $rows)
    {
    }

    public function headings(): array
    {
        return [
            'No',
            'Kode Program',
            'Kode Kegiatan',
            'Kode KRO',
            'Kode RO',
            'Kode Komponen',
            'Kode Subkomponen',
            'Kode Akun',
            'Sumber Dana',
            'Kode Item',
            'Uraian',
            'Volume',
            'Satuan',
            'Harga Satuan',
            'Jumlah Anggaran (Pagu)',
            'Sudah Dialokasikan',
            'Sisa Anggaran',
        ];
    }

    public function collection(): Collection
    {
        return $this->rows->values()->map(function ($item, $index) {
            return [
                $index + 1,
                $item->program_code,
                $item->activity_code,
                $item->kro_code,
                $item->ro_code,
                $item->component_code,
                $item->subcomponent_code,
                $item->account_code,
                $item->source_of_fund_code,
                $item->item_code,
                $item->description,
                (float) $item->volume,
                $item->unit,
                (float) $item->unit_price,
                (float) $item->pagu_amount,
                (float) $item->allocated_amount,
                (float) $item->remaining_amount,
            ];
        });
    }
}
