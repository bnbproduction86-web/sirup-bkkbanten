<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class ReportExcelExport implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle
{
    public function __construct(
        private readonly array $report
    ) {
    }

    public function title(): string
    {
        return substr($this->report['title'], 0, 31);
    }

    public function headings(): array
    {
        return $this->report['headings'];
    }

    public function collection(): Collection
    {
        return collect($this->report['rows']);
    }
}
