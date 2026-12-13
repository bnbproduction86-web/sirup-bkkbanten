<?php

namespace App\Services;

use App\Models\BudgetAccount;
use App\Models\FiscalYear;
use App\Models\RupPackage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ReportService
{
    public const REPORT_CATALOG = [
        'rka_summary' => 'Rekapitulasi Anggaran RKA',
        'rup_summary' => 'Rekapitulasi Paket RUP',
        'rup_by_program' => 'RUP Berdasarkan Program',
        'rup_by_activity' => 'RUP Berdasarkan Kegiatan',
        'rup_by_account' => 'RUP Berdasarkan Kode Akun',
        'rup_by_type' => 'RUP Berdasarkan Jenis Pengadaan',
        'rup_by_method' => 'RUP Berdasarkan Metode Pemilihan',
        'rup_by_way' => 'RUP Berdasarkan Cara Pengadaan',
        'rup_by_ppk' => 'RUP Berdasarkan PPK',
        'rup_by_status' => 'RUP Berdasarkan Status',
        'unallocated_budgets' => 'Daftar Anggaran Belum Dialokasikan',
        'rka_vs_rup' => 'Rekapitulasi Pagu RKA Dibandingkan Pagu RUP',
    ];

    public function generate(string $type, FiscalYear $fiscalYear, User $user, Request $request): array
    {
        if (! array_key_exists($type, self::REPORT_CATALOG)) {
            throw new \InvalidArgumentException("Jenis laporan '{$type}' tidak dikenali.");
        }

        $title = self::REPORT_CATALOG[$type];
        $fyId = $fiscalYear->id;

        return match ($type) {
            'rka_summary' => $this->rkaSummary($title, $fyId, $request),
            'rup_summary' => $this->rupSummary($title, $fyId, $user, $request),
            'rup_by_program' => $this->rupGrouped($title, $fyId, $user, $request, 'program_code', 'Kode Program'),
            'rup_by_activity' => $this->rupGrouped($title, $fyId, $user, $request, 'activity_code', 'Kode Kegiatan'),
            'rup_by_account' => $this->rupGrouped($title, $fyId, $user, $request, 'account_code', 'Kode Akun'),
            'rup_by_type' => $this->rupByRelation($title, $fyId, $user, $request, 'procurement_types', 'procurement_type_id', 'Jenis Pengadaan'),
            'rup_by_method' => $this->rupByRelation($title, $fyId, $user, $request, 'procurement_methods', 'procurement_method_id', 'Metode Pemilihan'),
            'rup_by_way' => $this->rupGrouped($title, $fyId, $user, $request, 'procurement_way', 'Cara Pengadaan', true),
            'rup_by_ppk' => $this->rupByPpk($title, $fyId, $user, $request),
            'rup_by_status' => $this->rupByStatus($title, $fyId, $user, $request),
            'unallocated_budgets' => $this->unallocatedBudgets($title, $fyId, $request),
            'rka_vs_rup' => $this->rkaVsRup($title, $fyId, $user, $request),
        };
    }

    private function baseRupQuery(int $fyId, User $user, Request $request): Builder
    {
        $query = RupPackage::query()->where('rup_packages.fiscal_year_id', $fyId);

        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            $query->where('rup_packages.ppk_user_id', $user->id);
        }

        if ($status = $request->query('status')) {
            $query->where('rup_packages.status', $status);
        }
        if ($typeId = $request->query('procurement_type_id')) {
            $query->where('rup_packages.procurement_type_id', $typeId);
        }
        if ($way = $request->query('procurement_way')) {
            $query->where('rup_packages.procurement_way', $way);
        }
        if ($filterUserId = $request->query('user_id')) {
            $uid = (int) $filterUserId;
            $query->where(function (Builder $uq) use ($uid) {
                $uq->where('rup_packages.created_by', $uid)
                    ->orWhere('rup_packages.ppk_user_id', $uid)
                    ->orWhere('rup_packages.kpa_user_id', $uid);
            });
        }
        if ($from = $request->query('date_from')) {
            $query->whereDate('rup_packages.created_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('rup_packages.created_at', '<=', $to);
        }

        return $query;
    }

    private function rkaSummary(string $title, int $fyId, Request $request): array
    {
        $rows = BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw(
                'program_code, activity_code, account_code,
                 COUNT(*) as jumlah_item,
                 COALESCE(SUM(pagu_amount), 0) as pagu_rka,
                 COALESCE(SUM(allocated_amount), 0) as teralokasi,
                 COALESCE(SUM(remaining_amount), 0) as sisa_pagu'
            )
            ->groupBy('program_code', 'activity_code', 'account_code')
            ->orderBy('program_code')
            ->orderBy('activity_code')
            ->orderBy('account_code')
            ->get()
            ->map(fn ($r, $i) => [
                $i + 1,
                $r->program_code,
                $r->activity_code,
                $r->account_code,
                (int) $r->jumlah_item,
                (float) $r->pagu_rka,
                (float) $r->teralokasi,
                (float) $r->sisa_pagu,
            ]);

        return [
            'type' => 'rka_summary',
            'title' => $title,
            'headings' => ['No', 'Program', 'Kegiatan', 'Kode Akun', 'Jml Item', 'Pagu RKA (Rp)', 'Teralokasi (Rp)', 'Sisa Pagu (Rp)'],
            'numeric_columns' => [5, 6, 7],
            'rows' => $rows->all(),
            'summary' => [
                'total_pagu_rka' => $rows->sum(fn ($r) => $r[5]),
                'total_teralokasi' => $rows->sum(fn ($r) => $r[6]),
                'total_sisa_pagu' => $rows->sum(fn ($r) => $r[7]),
            ],
        ];
    }

    private function rupSummary(string $title, int $fyId, User $user, Request $request): array
    {
        $packages = $this->baseRupQuery($fyId, $user, $request)
            ->with(['procurementType:id,name', 'procurementMethod:id,name', 'ppkUser:id,name'])
            ->orderBy('package_code')
            ->get();

        $rows = $packages->values()->map(fn (RupPackage $p, $i) => [
            $i + 1,
            $p->package_code,
            $p->name,
            $p->program_code . '/' . $p->activity_code . '/' . $p->account_code,
            strtoupper($p->procurement_way),
            $p->procurementType?->name ?? '-',
            $p->procurementMethod?->name ?? '-',
            $p->ppkUser?->name ?? '-',
            $this->formatScheduleDisplay($p->selection_start_date, $p->selection_end_date, $p->selection_schedule),
            $this->formatScheduleDisplay($p->execution_start_date, $p->execution_end_date, $p->execution_schedule),
            $this->formatScheduleDisplay($p->utilization_start_date, $p->utilization_end_date, $p->utilization_schedule),
            RupPackage::STATUS_LABELS[$p->status] ?? $p->status,
            (float) $p->total_pagu,
        ]);

        return [
            'type' => 'rup_summary',
            'title' => $title,
            'headings' => [
                'No', 'Kode Paket', 'Nama Paket', 'Prog/Keg/Akun', 'Cara', 'Jenis', 'Metode', 'PPK',
                'Tanggal Pemilihan', 'Tanggal Pelaksanaan', 'Tanggal Pemanfaatan',
                'Status', 'Nilai Pagu (Rp)',
            ],
            'numeric_columns' => [12],
            'rows' => $rows->all(),
            'summary' => [
                'total_paket' => $rows->count(),
                'total_nilai_rup' => $rows->sum(fn ($r) => $r[12]),
            ],
        ];
    }

    private function formatScheduleDisplay(mixed $start, mixed $end, ?string $fallback): string
    {
        if ($start && $end) {
            return $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y');
        }
        if ($start) {
            return $start->format('d/m/Y');
        }

        return $fallback ?: '-';
    }

    private function rupGrouped(string $title, int $fyId, User $user, Request $request, string $col, string $colLabel, bool $ucfirst = false): array
    {
        $rows = $this->baseRupQuery($fyId, $user, $request)
            ->selectRaw("{$col} as group_key, COUNT(*) as jumlah_paket, COALESCE(SUM(total_pagu), 0) as total_nilai")
            ->groupBy($col)
            ->orderBy($col)
            ->get()
            ->map(fn ($r, $i) => [
                $i + 1,
                $ucfirst ? ucfirst((string) $r->group_key) : ($r->group_key ?: '-'),
                (int) $r->jumlah_paket,
                (float) $r->total_nilai,
            ]);

        return [
            'type' => 'grouped',
            'title' => $title,
            'headings' => ['No', $colLabel, 'Jumlah Paket', 'Total Pagu RUP (Rp)'],
            'numeric_columns' => [3],
            'rows' => $rows->all(),
            'summary' => [
                'total_paket' => $rows->sum(fn ($r) => $r[2]),
                'total_nilai_rup' => $rows->sum(fn ($r) => $r[3]),
            ],
        ];
    }

    private function rupByRelation(string $title, int $fyId, User $user, Request $request, string $joinTable, string $fk, string $label): array
    {
        $rows = $this->baseRupQuery($fyId, $user, $request)
            ->join($joinTable, "rup_packages.{$fk}", '=', "{$joinTable}.id")
            ->selectRaw("{$joinTable}.name as label, COUNT(rup_packages.id) as jumlah_paket, COALESCE(SUM(rup_packages.total_pagu), 0) as total_nilai")
            ->groupBy("{$joinTable}.id", "{$joinTable}.name")
            ->orderBy("{$joinTable}.name")
            ->get()
            ->map(fn ($r, $i) => [
                $i + 1,
                $r->label,
                (int) $r->jumlah_paket,
                (float) $r->total_nilai,
            ]);

        return [
            'type' => 'grouped',
            'title' => $title,
            'headings' => ['No', $label, 'Jumlah Paket', 'Total Pagu RUP (Rp)'],
            'numeric_columns' => [3],
            'rows' => $rows->all(),
            'summary' => [
                'total_paket' => $rows->sum(fn ($r) => $r[2]),
                'total_nilai_rup' => $rows->sum(fn ($r) => $r[3]),
            ],
        ];
    }

    private function rupByPpk(string $title, int $fyId, User $user, Request $request): array
    {
        $rows = $this->baseRupQuery($fyId, $user, $request)
            ->leftJoin('users', 'rup_packages.ppk_user_id', '=', 'users.id')
            ->selectRaw("COALESCE(users.name, 'Belum Ditentukan') as ppk_name, COALESCE(users.nip, '-') as ppk_nip, COUNT(rup_packages.id) as jumlah_paket, COALESCE(SUM(rup_packages.total_pagu), 0) as total_nilai")
            ->groupBy('users.id', 'users.name', 'users.nip')
            ->orderBy('ppk_name')
            ->get()
            ->map(fn ($r, $i) => [
                $i + 1,
                $r->ppk_name,
                $r->ppk_nip,
                (int) $r->jumlah_paket,
                (float) $r->total_nilai,
            ]);

        return [
            'type' => 'rup_by_ppk',
            'title' => $title,
            'headings' => ['No', 'Nama PPK', 'NIP', 'Jumlah Paket', 'Total Pagu RUP (Rp)'],
            'numeric_columns' => [4],
            'rows' => $rows->all(),
            'summary' => [
                'total_paket' => $rows->sum(fn ($r) => $r[3]),
                'total_nilai_rup' => $rows->sum(fn ($r) => $r[4]),
            ],
        ];
    }

    private function rupByStatus(string $title, int $fyId, User $user, Request $request): array
    {
        $rows = $this->baseRupQuery($fyId, $user, $request)
            ->selectRaw('status, COUNT(*) as jumlah_paket, COALESCE(SUM(total_pagu), 0) as total_nilai')
            ->groupBy('status')
            ->get()
            ->map(fn ($r, $i) => [
                $i + 1,
                RupPackage::STATUS_LABELS[$r->status] ?? $r->status,
                (int) $r->jumlah_paket,
                (float) $r->total_nilai,
            ]);

        return [
            'type' => 'rup_by_status',
            'title' => $title,
            'headings' => ['No', 'Status Persetujuan', 'Jumlah Paket', 'Total Pagu RUP (Rp)'],
            'numeric_columns' => [3],
            'rows' => $rows->all(),
            'summary' => [
                'total_paket' => $rows->sum(fn ($r) => $r[2]),
                'total_nilai_rup' => $rows->sum(fn ($r) => $r[3]),
            ],
        ];
    }

    private function unallocatedBudgets(string $title, int $fyId, Request $request): array
    {
        $items = BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->where('remaining_amount', '>', 0)
            ->orderBy('program_code')
            ->orderBy('activity_code')
            ->orderBy('account_code')
            ->get();

        $rows = $items->values()->map(fn (BudgetAccount $b, $i) => [
            $i + 1,
            $b->program_code,
            $b->activity_code,
            $b->account_code,
            $b->item_code ?? '-',
            $b->description,
            (float) $b->pagu_amount,
            (float) $b->allocated_amount,
            (float) $b->remaining_amount,
        ]);

        return [
            'type' => 'unallocated_budgets',
            'title' => $title,
            'headings' => ['No', 'Program', 'Kegiatan', 'Akun', 'Item', 'Uraian', 'Pagu RKA (Rp)', 'Teralokasi (Rp)', 'Belum Dialokasikan (Rp)'],
            'numeric_columns' => [6, 7, 8],
            'rows' => $rows->all(),
            'summary' => [
                'total_item' => $rows->count(),
                'total_sisa_anggaran' => $rows->sum(fn ($r) => $r[8]),
            ],
        ];
    }

    private function rkaVsRup(string $title, int $fyId, User $user, Request $request): array
    {
        $rkaByProgram = BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw('program_code, COALESCE(SUM(pagu_amount), 0) as pagu_rka, COALESCE(SUM(allocated_amount), 0) as teralokasi, COALESCE(SUM(remaining_amount), 0) as sisa')
            ->groupBy('program_code')
            ->orderBy('program_code')
            ->get()
            ->keyBy('program_code');

        $rupByProgram = $this->baseRupQuery($fyId, $user, $request)
            ->selectRaw('program_code, COUNT(*) as jml_paket, COALESCE(SUM(total_pagu), 0) as pagu_rup')
            ->groupBy('program_code')
            ->get()
            ->keyBy('program_code');

        $programs = $rkaByProgram->keys()->merge($rupByProgram->keys())->unique()->sort()->values();

        $rows = $programs->map(function ($prog, $i) use ($rkaByProgram, $rupByProgram) {
            $rka = $rkaByProgram->get($prog);
            $rup = $rupByProgram->get($prog);
            $paguRka = (float) ($rka->pagu_rka ?? 0);
            $paguRup = (float) ($rup->pagu_rup ?? 0);
            $pct = $paguRka > 0 ? round(($paguRup / $paguRka) * 100, 2) : 0;

            return [
                $i + 1,
                $prog,
                (float) $paguRka,
                (int) ($rup->jml_paket ?? 0),
                (float) $paguRup,
                (float) ($rka->sisa ?? 0),
                "{$pct}%",
            ];
        });

        return [
            'type' => 'rka_vs_rup',
            'title' => $title,
            'headings' => ['No', 'Kode Program', 'Pagu RKA (Rp)', 'Jumlah Paket', 'Pagu RUP (Rp)', 'Sisa Belum Dialokasikan (Rp)', 'Persentase'],
            'numeric_columns' => [2, 4, 5],
            'rows' => $rows->all(),
            'summary' => [
                'total_pagu_rka' => $rows->sum(fn ($r) => $r[2]),
                'total_pagu_rup' => $rows->sum(fn ($r) => $r[4]),
                'total_sisa' => $rows->sum(fn ($r) => $r[5]),
            ],
        ];
    }
}
