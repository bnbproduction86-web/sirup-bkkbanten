<?php

namespace App\Http\Controllers\Api;

use App\Exports\ReportExcelExport;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reportService)
    {
    }

    public function catalog(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $items = collect(ReportService::REPORT_CATALOG)->map(fn ($title, $key) => [
            'key' => $key,
            'title' => $title,
        ])->values();

        $users = User::query()
            ->with('roles:id,name')
            ->whereHas('yearAccesses', fn ($q) => $q->where('fiscal_year_id', $fyId))
            ->orderBy('name')
            ->get(['id', 'name', 'username'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'role' => $u->getRoleNames()->first() ?? '-',
            ]);

        return response()->json([
            'data' => $items,
            'users' => $users,
        ]);
    }

    public function show(Request $request, string $type): JsonResponse
    {
        $fiscalYear = $request->attributes->get('fiscal_year');

        try {
            $report = $this->reportService->generate($type, $fiscalYear, $request->user(), $request);

            return response()->json($report);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }

    public function exportExcel(Request $request, string $type): BinaryFileResponse|JsonResponse
    {
        $fiscalYear = $request->attributes->get('fiscal_year');

        try {
            $report = $this->reportService->generate($type, $fiscalYear, $request->user(), $request);

            return Excel::download(
                new ReportExcelExport($report),
                "laporan-{$type}-ta-{$fiscalYear->year}.xlsx"
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }

    public function exportPdf(Request $request, string $type): Response|JsonResponse
    {
        $fiscalYear = $request->attributes->get('fiscal_year');

        try {
            $report = $this->reportService->generate($type, $fiscalYear, $request->user(), $request);
            $agencyName = AppSetting::getValue('agency_name', config('sirup.agency_name'));

            $pdf = Pdf::loadView('reports.rup-pdf', [
                'report' => $report,
                'fiscalYear' => $fiscalYear,
                'agencyName' => $agencyName,
                'user' => $request->user(),
            ])->setPaper('a4', 'landscape');

            return $pdf->download("laporan-{$type}-ta-{$fiscalYear->year}.pdf");
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }
}
