<?php

namespace App\Http\Controllers\Api;

use App\Exports\SirupLkppExport;
use App\Http\Controllers\Controller;
use App\Models\RupPackage;
use App\Models\RupPublication;
use App\Services\AuditLogService;
use App\Services\SirupLkppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SirupPublicationController extends Controller
{
    public function __construct(
        private readonly SirupLkppService $sirupService,
        private readonly AuditLogService $auditLog
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        // Ensure every KPA-approved package has a publication record
        $approvedWithoutPub = RupPackage::query()
            ->where('fiscal_year_id', $fyId)
            ->where('status', RupPackage::STATUS_READY_FOR_PUBLICATION)
            ->whereDoesntHave('publication')
            ->get();

        foreach ($approvedWithoutPub as $pkg) {
            $this->sirupService->preparePackage($pkg);
        }

        $query = RupPublication::query()
            ->with([
                'rupPackage' => fn ($q) => $q->with(['procurementType:id,name', 'procurementMethod:id,name', 'ppkUser:id,name']),
                'exportedBy:id,name',
            ])
            ->where('fiscal_year_id', $fyId);

        if ($status = $request->query('integration_status')) {
            $query->where('integration_status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('lkpp_rup_id', 'like', "%{$search}%")
                    ->orWhereHas('rupPackage', fn ($pq) => $pq->where('name', 'like', "%{$search}%")->orWhere('package_code', 'like', "%{$search}%"));
            });
        }

        $publications = $query->orderByDesc('id')->paginate((int) $request->query('per_page', 15));

        $summary = RupPublication::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw(
                "COUNT(*) as total,
                 SUM(CASE WHEN integration_status = 'ready_to_export' THEN 1 ELSE 0 END) as ready_to_export,
                 SUM(CASE WHEN integration_status = 'exported' THEN 1 ELSE 0 END) as exported,
                 SUM(CASE WHEN integration_status = 'published_manual' THEN 1 ELSE 0 END) as published_manual,
                 SUM(CASE WHEN is_complete = 0 THEN 1 ELSE 0 END) as incomplete"
            )->first();

        return response()->json([
            'publications' => $publications,
            'summary' => $summary,
        ]);
    }

    public function revalidate(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $pub = $this->sirupService->preparePackage($rupPackage);

        return response()->json([
            'message' => 'Validasi kelengkapan data SiRUP LKPP diperbarui.',
            'data' => $pub->load('rupPackage'),
        ]);
    }

    public function export(Request $request): BinaryFileResponse|JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $fiscalYear = $request->attributes->get('fiscal_year');

        $pubs = RupPublication::query()
            ->where('fiscal_year_id', $fyId)
            ->where('is_complete', true)
            ->get();

        if ($pubs->isEmpty()) {
            return response()->json([
                'message' => 'Belum ada paket yang disetujui KPA dan lengkap datanya untuk diekspor ke SiRUP LKPP.',
            ], 422);
        }

        $batchCode = 'LKPP-' . $fiscalYear->year . '-' . strtoupper(Str::random(5));
        $now = now();

        foreach ($pubs as $pub) {
            if ($pub->integration_status !== RupPublication::STATUS_PUBLISHED_MANUAL) {
                $pub->update([
                    'integration_status' => RupPublication::STATUS_EXPORTED,
                    'batch_code' => $batchCode,
                    'exported_by' => $request->user()->id,
                    'exported_at' => $now,
                ]);
            }
        }

        $this->auditLog->log(
            'sirup_lkpp',
            'exported',
            "Export paket siap publikasi SiRUP LKPP batch {$batchCode} ({$pubs->count()} paket)",
            $fyId,
            $request->user()->id,
            null,
            null,
            ['batch_code' => $batchCode, 'count' => $pubs->count()],
            $request
        );

        return Excel::download(
            new SirupLkppExport($pubs->fresh()),
            "sirup-lkpp-export-{$fiscalYear->year}-{$batchCode}.xlsx"
        );
    }

    public function markPublished(Request $request, RupPublication $rupPublication): JsonResponse
    {
        if ($rupPublication->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Data tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $validated = $request->validate([
            'lkpp_rup_id' => ['required', 'string', 'max:80'],
            'published_at' => ['nullable', 'date'],
            'sync_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $rupPublication->is_complete) {
            return response()->json([
                'message' => 'Data paket belum lengkap. Lengkapi paket terlebih dahulu sebelum menandai terpublikasi.',
            ], 422);
        }

        $rupPublication->update([
            'lkpp_rup_id' => trim($validated['lkpp_rup_id']),
            'integration_status' => RupPublication::STATUS_PUBLISHED_MANUAL,
            'published_at' => $validated['published_at'] ?? now(),
            'sync_notes' => $validated['sync_notes'] ?? 'Dipublikasikan secara manual ke portal SiRUP LKPP',
        ]);

        $this->auditLog->log(
            'sirup_lkpp',
            'published_manual',
            "Mencatat publikasi manual SiRUP LKPP ID {$rupPublication->lkpp_rup_id} untuk paket #{$rupPublication->rup_package_id}",
            $rupPublication->fiscal_year_id,
            $request->user()->id,
            RupPublication::class,
            $rupPublication->id,
            ['lkpp_rup_id' => $rupPublication->lkpp_rup_id],
            $request
        );

        return response()->json([
            'message' => 'Status publikasi SiRUP LKPP berhasil dicatat.',
            'data' => $rupPublication->fresh()->load('rupPackage'),
        ]);
    }
}
