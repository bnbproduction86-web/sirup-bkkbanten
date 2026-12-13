<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BudgetAccount;
use App\Models\RupApproval;
use App\Models\RupPackage;
use App\Models\RupPublication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $fiscalYear = $request->attributes->get('fiscal_year');
        $user = $request->user();
        $role = $user->getRoleNames()->first() ?? 'Tim Kerja';

        $budgetAgg = BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw(
                'COUNT(*) as total_accounts,
                 COALESCE(SUM(pagu_amount), 0) as total_pagu_rka,
                 COALESCE(SUM(allocated_amount), 0) as total_allocated,
                 COALESCE(SUM(remaining_amount), 0) as remaining_budget,
                 SUM(CASE WHEN allocated_amount = 0 THEN 1 ELSE 0 END) as uncompiled_accounts_count'
            )->first();

        $pkgBase = RupPackage::query()->where('fiscal_year_id', $fyId);
        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            $pkgBase->where('ppk_user_id', $user->id);
        } elseif ($user->hasRole('KPA') && ! $user->hasRole('Superadmin')) {
            $pkgBase->whereIn('status', [
                RupPackage::STATUS_APPROVED_PPK,
                RupPackage::STATUS_SUBMITTED_TO_KPA,
                RupPackage::STATUS_REVISION_KPA,
                RupPackage::STATUS_APPROVED_KPA,
                RupPackage::STATUS_READY_FOR_PUBLICATION,
            ]);
        }

        $pkgAgg = (clone $pkgBase)->selectRaw(
            "COUNT(*) as total_packages,
             COALESCE(SUM(total_pagu), 0) as total_package_value,
             SUM(CASE WHEN procurement_way = 'penyedia' THEN 1 ELSE 0 END) as penyedia_count,
             COALESCE(SUM(CASE WHEN procurement_way = 'penyedia' THEN total_pagu ELSE 0 END), 0) as penyedia_value,
             SUM(CASE WHEN procurement_way = 'swakelola' THEN 1 ELSE 0 END) as swakelola_count,
             COALESCE(SUM(CASE WHEN procurement_way = 'swakelola' THEN total_pagu ELSE 0 END), 0) as swakelola_value,
             SUM(CASE WHEN status = 'submitted_to_ppk' THEN 1 ELSE 0 END) as waiting_ppk_count,
             SUM(CASE WHEN status = 'submitted_to_kpa' THEN 1 ELSE 0 END) as waiting_kpa_count,
             SUM(CASE WHEN status = 'ready_for_publication' THEN 1 ELSE 0 END) as approved_count"
        )->first();

        $publishedCount = RupPublication::query()
            ->where('fiscal_year_id', $fyId)
            ->where('integration_status', RupPublication::STATUS_PUBLISHED_MANUAL)
            ->count();

        $totalRka = (float) ($budgetAgg->total_pagu_rka ?? 0);
        $totalAllocated = (float) ($budgetAgg->total_allocated ?? 0);

        $byType = (clone $pkgBase)
            ->join('procurement_types', 'rup_packages.procurement_type_id', '=', 'procurement_types.id')
            ->selectRaw('procurement_types.name as label, COUNT(rup_packages.id) as count, COALESCE(SUM(rup_packages.total_pagu), 0) as value')
            ->groupBy('procurement_types.id', 'procurement_types.name')
            ->get();

        $byMethod = (clone $pkgBase)
            ->join('procurement_methods', 'rup_packages.procurement_method_id', '=', 'procurement_methods.id')
            ->selectRaw('procurement_methods.name as label, COUNT(rup_packages.id) as count, COALESCE(SUM(rup_packages.total_pagu), 0) as value')
            ->groupBy('procurement_methods.id', 'procurement_methods.name')
            ->get();

        $byStatusRaw = (clone $pkgBase)
            ->selectRaw('status, COUNT(*) as count, COALESCE(SUM(total_pagu), 0) as value')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $byStatus = collect(RupPackage::STATUS_LABELS)->map(function ($label, $code) use ($byStatusRaw) {
            $row = $byStatusRaw->get($code);

            return [
                'status' => $code,
                'label' => $label,
                'count' => (int) ($row->count ?? 0),
                'value' => (float) ($row->value ?? 0),
            ];
        })->values();

        $budgetByProgram = BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw('program_code, COALESCE(SUM(pagu_amount), 0) as total_pagu, COALESCE(SUM(allocated_amount), 0) as allocated, COALESCE(SUM(remaining_amount), 0) as remaining')
            ->groupBy('program_code')
            ->orderBy('program_code')
            ->get();

        $recentApprovals = RupApproval::query()
            ->with(['rupPackage:id,package_code,name,total_pagu', 'user:id,name'])
            ->where('fiscal_year_id', $fyId)
            ->orderByDesc('acted_at')
            ->limit(8)
            ->get();

        $pendingQueueQuery = (clone $pkgBase)
            ->with(['procurementType:id,name', 'ppkUser:id,name', 'creator:id,name']);

        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            $pendingQueueQuery->where('status', RupPackage::STATUS_SUBMITTED_TO_PPK);
        } elseif ($user->hasRole('KPA') && ! $user->hasRole('Superadmin')) {
            $pendingQueueQuery->where('status', RupPackage::STATUS_SUBMITTED_TO_KPA);
        } elseif ($user->hasRole('Tim Kerja')) {
            $pendingQueueQuery->whereIn('status', [RupPackage::STATUS_DRAFT, RupPackage::STATUS_REVISION_PPK, RupPackage::STATUS_REVISION_KPA]);
        } else {
            $pendingQueueQuery->whereIn('status', [RupPackage::STATUS_SUBMITTED_TO_PPK, RupPackage::STATUS_SUBMITTED_TO_KPA]);
        }

        return response()->json([
            'role' => $role,
            'fiscal_year' => $fiscalYear,
            'stats' => [
                'total_pagu_rka' => $totalRka,
                'total_allocated' => $totalAllocated,
                'remaining_budget' => (float) ($budgetAgg->remaining_budget ?? 0),
                'compilation_percentage' => $totalRka > 0 ? round(($totalAllocated / $totalRka) * 100, 2) : 0,
                'total_packages' => (int) ($pkgAgg->total_packages ?? 0),
                'total_package_value' => (float) ($pkgAgg->total_package_value ?? 0),
                'total_penyedia' => (int) ($pkgAgg->penyedia_count ?? 0),
                'total_penyedia_value' => (float) ($pkgAgg->penyedia_value ?? 0),
                'total_swakelola' => (int) ($pkgAgg->swakelola_count ?? 0),
                'total_swakelola_value' => (float) ($pkgAgg->swakelola_value ?? 0),
                'uncompiled_accounts_count' => (int) ($budgetAgg->uncompiled_accounts_count ?? 0),
                'waiting_ppk' => (int) ($pkgAgg->waiting_ppk_count ?? 0),
                'waiting_kpa' => (int) ($pkgAgg->waiting_kpa_count ?? 0),
                'approved_packages' => (int) ($pkgAgg->approved_count ?? 0),
                'published_sirup' => $publishedCount,
            ],
            'charts' => [
                'compilation' => [
                    ['label' => 'Teralokasi RUP', 'value' => $totalAllocated],
                    ['label' => 'Belum Dialokasikan', 'value' => (float) ($budgetAgg->remaining_budget ?? 0)],
                ],
                'by_procurement_type' => $byType,
                'by_procurement_method' => $byMethod,
                'approval_progress' => $byStatus,
                'budget_by_program' => $budgetByProgram,
            ],
            'recent_approvals' => $recentApprovals,
            'action_queue' => $pendingQueueQuery->orderByDesc('updated_at')->limit(8)->get(),
        ]);
    }
}
