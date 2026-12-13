<?php

namespace App\Services;

use App\Models\BudgetAccount;
use App\Models\FiscalYear;
use App\Models\RkaImport;
use App\Models\RkaImportDetail;
use App\Models\RkaItem;
use App\Models\RupPackageBudget;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class RkaImportService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function preview(UploadedFile $file, FiscalYear $fiscalYear, int $userId): array
    {
        $expectedColumns = config('sirup.expected_rka_columns');
        $storedPath = $file->store('rka-imports', 'local');
        $fullPath = Storage::disk('local')->path($storedPath);
        $fileHash = hash_file('sha256', $fullPath);

        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($fullPath);

        $selectedSheetName = null;
        $sheetRows = [];
        $foundHeaders = [];

        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            $rows = $sheet->toArray(null, true, false, false);
            if (empty($rows)) {
                continue;
            }
            $headerRow = array_map(fn ($v) => strtolower(trim((string) ($v ?? ''))), $rows[0]);
            if ($headerRow === $expectedColumns || count(array_intersect($expectedColumns, $headerRow)) >= 40) {
                $selectedSheetName = $sheetName;
                $sheetRows = $rows;
                $foundHeaders = $headerRow;
                break;
            }
        }

        if (! $selectedSheetName) {
            $firstSheet = $spreadsheet->getSheet(0);
            $firstRows = $firstSheet->toArray(null, true, false, false);
            $foundHeaders = isset($firstRows[0])
                ? array_map(fn ($v) => strtolower(trim((string) ($v ?? ''))), $firstRows[0])
                : [];
            $missingCols = array_values(array_diff($expectedColumns, $foundHeaders));
            $extraCols = array_values(array_diff($foundHeaders, $expectedColumns));

            Storage::disk('local')->delete($storedPath);

            return [
                'header_valid' => false,
                'message' => 'Struktur kolom header Excel tidak sesuai dengan 44 kolom RKA yang dipersyaratkan.',
                'expected_columns' => $expectedColumns,
                'found_columns' => $foundHeaders,
                'missing_columns' => $missingCols,
                'extra_columns' => $extraCols,
            ];
        }

        $missingCols = array_values(array_diff($expectedColumns, $foundHeaders));
        $extraCols = array_values(array_diff($foundHeaders, $expectedColumns));
        if (! empty($missingCols) || $foundHeaders !== $expectedColumns) {
            Storage::disk('local')->delete($storedPath);

            return [
                'header_valid' => false,
                'message' => 'Urutan atau nama kolom header Excel tidak cocok dengan 44 kolom standar RKA.',
                'expected_columns' => $expectedColumns,
                'found_columns' => $foundHeaders,
                'missing_columns' => $missingCols,
                'extra_columns' => $extraCols,
            ];
        }

        $existingHashes = RkaItem::query()
            ->where('fiscal_year_id', $fiscalYear->id)
            ->pluck('row_hash')
            ->flip()
            ->all();

        $seenInFile = [];
        $validCount = 0;
        $invalidCount = 0;
        $duplicateCount = 0;
        $totalAmount = 0.0;
        $headerRowCount = 0;
        $detailItemCount = 0;
        $parsedDetails = [];

        foreach ($sheetRows as $index => $rawRow) {
            if ($index === 0) {
                continue;
            }

            // Skip completely blank trailing rows
            $nonEmptyCells = array_filter($rawRow, fn ($val) => $val !== null && trim((string) $val) !== '');
            if (empty($nonEmptyCells)) {
                continue;
            }

            $excelRowNumber = $index + 1;
            $assoc = [];
            foreach ($expectedColumns as $colIndex => $colName) {
                $val = $rawRow[$colIndex] ?? null;
                $assoc[$colName] = is_string($val) ? trim($val) : $val;
            }

            // Preserve original kdsubkomponen value when present while trimming only pure whitespace noise
            if (isset($rawRow[9]) && is_string($rawRow[9])) {
                $assoc['kdsubkomponen'] = $rawRow[9];
            }

            $rowHash = $this->computeRowHash($assoc);
            $errors = $this->validateRow($assoc, $fiscalYear->year);

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'invalid';
                $invalidCount++;
            } elseif (isset($existingHashes[$rowHash]) || isset($seenInFile[$rowHash])) {
                $status = 'duplicate';
                $duplicateCount++;
                $errors[] = isset($existingHashes[$rowHash])
                    ? 'Data duplikat: baris ini sudah pernah diimport pada tahun anggaran yang sama.'
                    : 'Data duplikat di dalam file Excel pada baris sebelumnya.';
            } else {
                $validCount++;
            }

            $seenInFile[$rowHash] = $excelRowNumber;

            $jmlang = $this->toNumeric($assoc['jmlang']);
            $isHeader = ((string) ($assoc['header6'] ?? '') === '1') && $jmlang == 0.0;
            if ($status === 'valid') {
                $totalAmount += $jmlang;
                if ($isHeader) {
                    $headerRowCount++;
                } else {
                    $detailItemCount++;
                }
            }

            $parsedDetails[] = [
                'row_number' => $excelRowNumber,
                'row_hash' => $rowHash,
                'status' => $status,
                'error_messages' => $errors,
                'raw_data' => $assoc,
                'is_header' => $isHeader,
                'jmlang' => $jmlang,
            ];
        }

        $totalRows = count($parsedDetails);
        if ($totalRows === 0) {
            Storage::disk('local')->delete($storedPath);

            return [
                'header_valid' => false,
                'message' => 'File Excel tidak memiliki baris data setelah header.',
            ];
        }

        $import = DB::transaction(function () use (
            $fiscalYear,
            $userId,
            $file,
            $storedPath,
            $selectedSheetName,
            $fileHash,
            $totalRows,
            $validCount,
            $invalidCount,
            $duplicateCount,
            $totalAmount,
            $headerRowCount,
            $detailItemCount,
            $parsedDetails
        ) {
            $import = RkaImport::create([
                'fiscal_year_id' => $fiscalYear->id,
                'user_id' => $userId,
                'import_code' => 'IMP-' . $fiscalYear->year . '-' . strtoupper(Str::random(6)),
                'filename' => $file->getClientOriginalName(),
                'stored_path' => $storedPath,
                'sheet_name' => $selectedSheetName,
                'file_size' => $file->getSize(),
                'file_hash' => $fileHash,
                'total_rows' => $totalRows,
                'valid_rows' => $validCount,
                'invalid_rows' => $invalidCount,
                'duplicate_rows' => $duplicateCount,
                'total_amount' => $totalAmount,
                'status' => 'preview',
                'validation_summary' => [
                    'header_rows' => $headerRowCount,
                    'detail_item_rows' => $detailItemCount,
                    'can_commit' => $validCount > 0 && $invalidCount === 0,
                ],
            ]);

            $detailChunks = array_chunk(array_map(fn ($d) => [
                'rka_import_id' => $import->id,
                'row_number' => $d['row_number'],
                'row_hash' => $d['row_hash'],
                'status' => $d['status'],
                'error_messages' => json_encode($d['error_messages']),
                'raw_data' => json_encode($d['raw_data']),
                'created_at' => now(),
                'updated_at' => now(),
            ], $parsedDetails), 100);

            foreach ($detailChunks as $chunk) {
                RkaImportDetail::insert($chunk);
            }

            return $import;
        });

        $this->auditLog->log(
            'rka_imports',
            'preview',
            "Upload & preview file RKA {$file->getClientOriginalName()} ({$totalRows} baris, total Rp" . number_format($totalAmount, 0, ',', '.') . ')',
            $fiscalYear->id,
            $userId,
            RkaImport::class,
            $import->id,
            [
                'valid_rows' => $validCount,
                'invalid_rows' => $invalidCount,
                'duplicate_rows' => $duplicateCount,
            ]
        );

        return [
            'header_valid' => true,
            'import' => $import->load('user:id,name,username'),
            'preview_rows' => array_map(fn ($d) => [
                'row_number' => $d['row_number'],
                'status' => $d['status'],
                'errors' => $d['error_messages'],
                'is_header' => $d['is_header'],
                'thang' => $d['raw_data']['thang'],
                'kdsatker' => $d['raw_data']['kdsatker'],
                'kdprog' => $d['raw_data']['kdprog'],
                'kdkeg' => $d['raw_data']['kdkeg'],
                'kdkro' => $d['raw_data']['kdkro'],
                'kdro' => $d['raw_data']['kdro'],
                'kdkomponen' => $d['raw_data']['kdkomponen'],
                'kdsubkomponen' => trim((string) ($d['raw_data']['kdsubkomponen'] ?? '')),
                'kdakun' => $d['raw_data']['kdakun'],
                'kdsd' => $d['raw_data']['kdsd'],
                'kditem' => $d['raw_data']['kditem'],
                'rincian' => $d['raw_data']['rincian'],
                'totvol' => $this->toNumeric($d['raw_data']['totvol']),
                'satuan' => $d['raw_data']['satuan'],
                'hrgsat' => $this->toNumeric($d['raw_data']['hrgsat']),
                'jmlang' => $d['jmlang'],
            ], $parsedDetails),
        ];
    }

    public function commit(RkaImport $import, int $userId, bool $skipDuplicates = false): RkaImport
    {
        if ($import->status !== 'preview') {
            throw new \RuntimeException('Import ini tidak berada dalam status preview untuk disimpan.');
        }

        if ($import->invalid_rows > 0) {
            throw new \RuntimeException("Terdapat {$import->invalid_rows} baris tidak valid. Perbaiki file Excel sebelum menyimpan.");
        }

        if ($import->duplicate_rows > 0 && ! $skipDuplicates) {
            throw new \RuntimeException("Terdapat {$import->duplicate_rows} baris duplikat. Centang opsi lewati duplikat atau bersihkan data terlebih dahulu.");
        }

        if ($import->valid_rows === 0) {
            throw new \RuntimeException('Tidak ada baris data valid untuk disimpan ke database.');
        }

        DB::transaction(function () use ($import, $userId) {
            $validDetails = $import->details()
                ->where('status', 'valid')
                ->orderBy('row_number')
                ->get();

            $existingHashes = RkaItem::query()
                ->where('fiscal_year_id', $import->fiscal_year_id)
                ->pluck('row_hash')
                ->flip()
                ->all();

            $committedAmount = 0.0;
            $committedCount = 0;

            foreach ($validDetails as $detail) {
                if (isset($existingHashes[$detail->row_hash])) {
                    throw new \RuntimeException("Terjadi duplikasi data pada baris {$detail->row_number} saat penyimpanan.");
                }

                $raw = $detail->raw_data;
                $jmlang = $this->toNumeric($raw['jmlang'] ?? 0);
                $isHeader = ((string) ($raw['header6'] ?? '') === '1') && $jmlang == 0.0;

                $item = RkaItem::create([
                    'fiscal_year_id' => $import->fiscal_year_id,
                    'rka_import_id' => $import->id,
                    'row_number' => $detail->row_number,
                    'is_header' => $isHeader,
                    'row_hash' => $detail->row_hash,
                    'thang' => (string) ($raw['thang'] ?? ''),
                    'kdsatker' => (string) ($raw['kdsatker'] ?? ''),
                    'kdkl' => $this->nullableStr($raw['kdkl'] ?? null),
                    'kdes' => $this->nullableStr($raw['kdes'] ?? null),
                    'kdprog' => (string) ($raw['kdprog'] ?? ''),
                    'kdkeg' => (string) ($raw['kdkeg'] ?? ''),
                    'kdkro' => (string) ($raw['kdkro'] ?? ''),
                    'kdro' => (string) ($raw['kdro'] ?? ''),
                    'kdkomponen' => (string) ($raw['kdkomponen'] ?? ''),
                    'kdsubkomponen' => $this->nullableStr($raw['kdsubkomponen'] ?? null),
                    'kdakun' => (string) ($raw['kdakun'] ?? ''),
                    'kdsd' => $this->nullableStr($raw['kdsd'] ?? null),
                    'header1' => $this->nullableStr($raw['header1'] ?? null),
                    'header2' => $this->nullableStr($raw['header2'] ?? null),
                    'header3' => $this->nullableStr($raw['header3'] ?? null),
                    'header4' => $this->nullableStr($raw['header4'] ?? null),
                    'header5' => $this->nullableStr($raw['header5'] ?? null),
                    'header6' => $this->nullableStr($raw['header6'] ?? null),
                    'kditem' => $this->nullableStr($raw['kditem'] ?? null),
                    'rincian' => (string) ($raw['rincian'] ?? ''),
                    'vol1' => $this->toNumeric($raw['vol1'] ?? 0),
                    'sat1' => $this->nullableStr($raw['sat1'] ?? null),
                    'vol2' => $this->toNumeric($raw['vol2'] ?? 0),
                    'sat2' => $this->nullableStr($raw['sat2'] ?? null),
                    'vol3' => $this->toNumeric($raw['vol3'] ?? 0),
                    'sat3' => $this->nullableStr($raw['sat3'] ?? null),
                    'vol4' => $this->toNumeric($raw['vol4'] ?? 0),
                    'sat4' => $this->nullableStr($raw['sat4'] ?? null),
                    'totvol' => $this->toNumeric($raw['totvol'] ?? 0),
                    'satuan' => $this->nullableStr($raw['satuan'] ?? null),
                    'hrgsat' => $this->toNumeric($raw['hrgsat'] ?? 0),
                    'jmlang' => $jmlang,
                    'pok1' => $this->toNumeric($raw['pok1'] ?? 0),
                    'pok2' => $this->toNumeric($raw['pok2'] ?? 0),
                    'pok3' => $this->toNumeric($raw['pok3'] ?? 0),
                    'pok4' => $this->toNumeric($raw['pok4'] ?? 0),
                    'pok5' => $this->toNumeric($raw['pok5'] ?? 0),
                    'pok6' => $this->toNumeric($raw['pok6'] ?? 0),
                    'pok7' => $this->toNumeric($raw['pok7'] ?? 0),
                    'pok8' => $this->toNumeric($raw['pok8'] ?? 0),
                    'pok9' => $this->toNumeric($raw['pok9'] ?? 0),
                    'pok10' => $this->toNumeric($raw['pok10'] ?? 0),
                    'pok11' => $this->toNumeric($raw['pok11'] ?? 0),
                    'pok12' => $this->toNumeric($raw['pok12'] ?? 0),
                ]);

                if (! $isHeader && $jmlang > 0) {
                    BudgetAccount::create([
                        'fiscal_year_id' => $import->fiscal_year_id,
                        'rka_item_id' => $item->id,
                        'program_code' => trim((string) $item->kdprog),
                        'activity_code' => trim((string) $item->kdkeg),
                        'kro_code' => trim((string) $item->kdkro),
                        'ro_code' => trim((string) $item->kdro),
                        'component_code' => trim((string) $item->kdkomponen),
                        'subcomponent_code' => trim((string) ($item->kdsubkomponen ?? '')),
                        'account_code' => trim((string) $item->kdakun),
                        'source_of_fund_code' => trim((string) ($item->kdsd ?? '')),
                        'item_code' => trim((string) ($item->kditem ?? '')),
                        'description' => $item->rincian,
                        'volume' => $item->totvol,
                        'unit' => $item->satuan,
                        'unit_price' => $item->hrgsat,
                        'pagu_amount' => $jmlang,
                        'allocated_amount' => 0,
                        'remaining_amount' => $jmlang,
                        'is_active' => true,
                    ]);
                }

                $committedAmount += $jmlang;
                $committedCount++;
            }

            $import->update([
                'status' => 'completed',
                'total_amount' => $committedAmount,
                'committed_at' => now(),
            ]);

            $this->auditLog->log(
                'rka_imports',
                'committed',
                "Menyimpan hasil import RKA {$import->import_code} ({$committedCount} baris, total Rp" . number_format($committedAmount, 0, ',', '.') . ')',
                $import->fiscal_year_id,
                $userId,
                RkaImport::class,
                $import->id,
                ['committed_rows' => $committedCount, 'total_amount' => $committedAmount]
            );
        });

        return $import->fresh()->load('user:id,name,username');
    }

    public function rollback(RkaImport $import, int $userId, ?string $reason = null): RkaImport
    {
        if ($import->status !== 'completed') {
            throw new \RuntimeException('Hanya import yang berstatus selesai (completed) yang dapat di-rollback.');
        }

        DB::transaction(function () use ($import, $userId, $reason) {
            $budgetAccountIds = BudgetAccount::query()
                ->whereIn('rka_item_id', RkaItem::query()->where('rka_import_id', $import->id)->select('id'))
                ->pluck('id');

            if ($budgetAccountIds->isNotEmpty()) {
                $usedCount = RupPackageBudget::query()
                    ->whereIn('budget_account_id', $budgetAccountIds)
                    ->whereHas('rupPackage', fn ($q) => $q->whereNull('deleted_at'))
                    ->count();

                if ($usedCount > 0) {
                    throw new \RuntimeException('Rollback ditolak: terdapat sumber anggaran dari import ini yang sudah dialokasikan ke paket RUP.');
                }

                BudgetAccount::withTrashed()->whereIn('id', $budgetAccountIds)->forceDelete();
            }

            RkaItem::withTrashed()->where('rka_import_id', $import->id)->forceDelete();

            $import->update([
                'status' => 'rolled_back',
                'rolled_back_at' => now(),
                'rolled_back_by' => $userId,
                'notes' => $reason ?? $import->notes,
            ]);

            $this->auditLog->log(
                'rka_imports',
                'rolled_back',
                "Rollback import RKA {$import->import_code}" . ($reason ? " ({$reason})" : ''),
                $import->fiscal_year_id,
                $userId,
                RkaImport::class,
                $import->id,
                ['reason' => $reason]
            );
        });

        return $import->fresh()->load(['user:id,name,username', 'rolledBackBy:id,name,username']);
    }

    private function validateRow(array $row, int $expectedYear): array
    {
        $errors = [];

        $requiredStrings = ['thang', 'kdsatker', 'kdprog', 'kdkeg', 'kdkro', 'kdro', 'kdkomponen', 'kdakun', 'rincian'];
        foreach ($requiredStrings as $field) {
            if ($row[$field] === null || trim((string) $row[$field]) === '') {
                $errors[] = "Kolom wajib '{$field}' kosong.";
            }
        }

        if (($row['thang'] ?? '') !== '' && (int) $row['thang'] !== $expectedYear) {
            $errors[] = "Tahun anggaran pada baris ({$row['thang']}) tidak sesuai dengan tahun anggaran aktif ({$expectedYear}).";
        }

        if (($row['kdakun'] ?? '') !== '' && ! preg_match('/^\d{6}$/', trim((string) $row['kdakun']))) {
            $errors[] = "Kode akun ({$row['kdakun']}) harus terdiri dari 6 digit angka.";
        }

        foreach (['totvol', 'hrgsat', 'jmlang'] as $numField) {
            $rawVal = $row[$numField] ?? 0;
            if ($rawVal !== null && $rawVal !== '' && ! is_numeric($rawVal)) {
                $errors[] = "Kolom '{$numField}' harus berupa angka.";
            } elseif ((float) $rawVal < 0) {
                $errors[] = "Kolom '{$numField}' tidak boleh bernilai negatif.";
            }
        }

        return $errors;
    }

    private function computeRowHash(array $row): string
    {
        $parts = [
            trim((string) ($row['thang'] ?? '')),
            trim((string) ($row['kdsatker'] ?? '')),
            trim((string) ($row['kdprog'] ?? '')),
            trim((string) ($row['kdkeg'] ?? '')),
            trim((string) ($row['kdkro'] ?? '')),
            trim((string) ($row['kdro'] ?? '')),
            trim((string) ($row['kdkomponen'] ?? '')),
            trim((string) ($row['kdsubkomponen'] ?? '')),
            trim((string) ($row['kdakun'] ?? '')),
            trim((string) ($row['kdsd'] ?? '')),
            trim((string) ($row['header5'] ?? '')),
            trim((string) ($row['header6'] ?? '')),
            trim((string) ($row['kditem'] ?? '')),
            trim((string) ($row['rincian'] ?? '')),
        ];

        return hash('sha256', implode('|', $parts));
    }

    private function toNumeric(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return round((float) $value, 2);
    }

    private function nullableStr(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = (string) $value;

        return trim($str) === '' ? null : $str;
    }
}
