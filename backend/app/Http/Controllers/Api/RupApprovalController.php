<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RupApproval;
use App\Models\RupPackage;
use App\Services\ApprovalWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RupApprovalController extends Controller
{
    public function __construct(private readonly ApprovalWorkflowService $workflowService)
    {
    }

    public function queue(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $user = $request->user();

        $query = RupPackage::query()
            ->with([
                'procurementType:id,code,name',
                'procurementMethod:id,code,name',
                'ppkUser:id,name,nip',
                'creator:id,name',
                'approvals.user:id,name',
            ])
            ->where('fiscal_year_id', $fyId);

        $scope = $request->query('scope', 'pending');

        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            $query->where('ppk_user_id', $user->id);
            if ($scope === 'pending') {
                $query->where('status', RupPackage::STATUS_SUBMITTED_TO_PPK);
            }
        } elseif ($user->hasRole('KPA') && ! $user->hasRole('Superadmin')) {
            if ($scope === 'pending') {
                $query->where('status', RupPackage::STATUS_SUBMITTED_TO_KPA);
            } else {
                $query->whereIn('status', [
                    RupPackage::STATUS_SUBMITTED_TO_KPA,
                    RupPackage::STATUS_REVISION_KPA,
                    RupPackage::STATUS_APPROVED_KPA,
                    RupPackage::STATUS_READY_FOR_PUBLICATION,
                ]);
            }
        } elseif ($scope === 'pending') {
            $query->whereIn('status', [
                RupPackage::STATUS_SUBMITTED_TO_PPK,
                RupPackage::STATUS_SUBMITTED_TO_KPA,
            ]);
        }

        return response()->json($query->orderByDesc('updated_at')->paginate((int) $request->query('per_page', 15)));
    }

    public function history(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $user = $request->user();

        $query = RupApproval::query()
            ->with([
                'rupPackage:id,package_code,name,total_pagu,status,ppk_user_id',
                'user:id,name,username',
            ])
            ->where('fiscal_year_id', $fyId);

        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            $query->whereHas('rupPackage', fn ($q) => $q->where('ppk_user_id', $user->id));
        }

        return response()->json($query->orderByDesc('acted_at')->orderByDesc('id')->paginate((int) $request->query('per_page', 20)));
    }

    public function submit(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('submit', $rupPackage);

        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);

        try {
            $pkg = $this->workflowService->submitToPpk($rupPackage, $request->user(), $validated['notes'] ?? null);

            return response()->json([
                'message' => 'Paket RUP berhasil diajukan kepada PPK.',
                'data' => $pkg,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function approvePpk(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('approvePpk', $rupPackage);

        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);

        try {
            $pkg = $this->workflowService->approveByPpk($rupPackage, $request->user(), $validated['notes'] ?? null);

            return response()->json([
                'message' => 'Paket disetujui PPK dan diteruskan kepada KPA.',
                'data' => $pkg,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function revisePpk(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('revisePpk', $rupPackage);

        $validated = $request->validate([
            'notes' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        try {
            $pkg = $this->workflowService->reviseByPpk($rupPackage, $request->user(), $validated['notes']);

            return response()->json([
                'message' => 'Paket dikembalikan kepada Tim Kerja untuk revisi.',
                'data' => $pkg,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function approveKpa(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('approveKpa', $rupPackage);

        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);

        try {
            $pkg = $this->workflowService->approveByKpa($rupPackage, $request->user(), $validated['notes'] ?? null);

            return response()->json([
                'message' => 'Paket disetujui KPA dan berstatus Siap Publikasi.',
                'data' => $pkg,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function reviseKpa(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('reviseKpa', $rupPackage);

        $validated = $request->validate([
            'notes' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        try {
            $pkg = $this->workflowService->reviseByKpa($rupPackage, $request->user(), $validated['notes']);

            return response()->json([
                'message' => 'Paket dikembalikan oleh KPA untuk revisi.',
                'data' => $pkg,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
