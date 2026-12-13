<?php

namespace App\Http\Controllers\Api;

use App\Exports\RkaImportResultExport;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\RkaImport;
use App\Services\RkaImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RkaImportController extends Controller
{
    public function __construct(private readonly RkaImportService $importService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $imports = RkaImport::query()
            ->with(['user:id,name,username', 'rolledBackBy:id,name,username'])
            ->where('fiscal_year_id', $fyId)
            ->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 15));

        return response()->json($imports);
    }

    public function preview(Request $request): JsonResponse
    {
        $maxKb = (int) AppSetting::getValue('max_upload_kb', config('sirup.max_upload_kb', 10240));

        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/octet-stream',
                "max:{$maxKb}",
            ],
        ]);

        $fiscalYear = $request->attributes->get('fiscal_year');
        $result = $this->importService->preview($request->file('file'), $fiscalYear, $request->user()->id);

        if (! $result['header_valid']) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function show(Request $request, RkaImport $rkaImport): JsonResponse
    {
        if ($rkaImport->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Data import tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $rkaImport->load(['user:id,name,username', 'rolledBackBy:id,name,username']);
        $details = $rkaImport->details()->orderBy('row_number')->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'import' => $rkaImport,
            'details' => $details,
        ]);
    }

    public function commit(Request $request, RkaImport $rkaImport): JsonResponse
    {
        if ($rkaImport->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Data import tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $skipDuplicates = $request->boolean('skip_duplicates', false);

        try {
            $committed = $this->importService->commit($rkaImport, $request->user()->id, $skipDuplicates);

            return response()->json([
                'message' => 'Data RKA berhasil disimpan ke database.',
                'import' => $committed,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function rollback(Request $request, RkaImport $rkaImport): JsonResponse
    {
        if ($rkaImport->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Data import tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $rolledBack = $this->importService->rollback(
                $rkaImport,
                $request->user()->id,
                $validated['reason'] ?? null
            );

            return response()->json([
                'message' => 'Import RKA berhasil di-rollback.',
                'import' => $rolledBack,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function download(Request $request, RkaImport $rkaImport): BinaryFileResponse|JsonResponse
    {
        if ($rkaImport->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Data import tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $filename = "hasil-import-{$rkaImport->import_code}.xlsx";

        return Excel::download(new RkaImportResultExport($rkaImport), $filename);
    }
}
