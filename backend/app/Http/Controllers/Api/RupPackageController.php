<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\BudgetAccount;
use App\Models\ProcurementMethod;
use App\Models\ProcurementType;
use App\Models\RupPackage;
use App\Models\SelfManagedType;
use App\Models\User;
use App\Services\RupPackageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RupPackageController extends Controller
{
    public function __construct(private readonly RupPackageService $rupService)
    {
    }

    public function masters(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $ppkUsers = User::query()
            ->role('PPK')
            ->where('is_active', true)
            ->whereHas('yearAccesses', fn ($q) => $q->where('fiscal_year_id', $fyId))
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'jabatan']);

        return response()->json([
            'procurement_types' => ProcurementType::where('is_active', true)->orderBy('id')->get(),
            'procurement_methods' => ProcurementMethod::where('is_active', true)->orderBy('id')->get(),
            'self_managed_types' => SelfManagedType::where('is_active', true)->orderBy('id')->get(),
            'ppk_users' => $ppkUsers,
            'statuses' => RupPackage::STATUS_LABELS,
            'allow_multi_budget_per_package' => (bool) AppSetting::getValue('allow_multi_budget_per_package', true),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', RupPackage::class);

        $fyId = $request->attributes->get('fiscal_year_id');
        $user = $request->user();

        $query = RupPackage::query()
            ->with([
                'procurementType:id,code,name',
                'procurementMethod:id,code,name',
                'selfManagedType:id,code,name',
                'ppkUser:id,name,nip',
                'creator:id,name',
                'publication:id,rup_package_id,integration_status,lkpp_rup_id',
            ])
            ->where('fiscal_year_id', $fyId);

        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            $query->where('ppk_user_id', $user->id);
        } elseif ($user->hasRole('KPA') && ! $user->hasRole('Superadmin')) {
            $query->whereIn('status', [
                RupPackage::STATUS_APPROVED_PPK,
                RupPackage::STATUS_SUBMITTED_TO_KPA,
                RupPackage::STATUS_REVISION_KPA,
                RupPackage::STATUS_APPROVED_KPA,
                RupPackage::STATUS_READY_FOR_PUBLICATION,
            ]);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('package_code', 'like', "%{$search}%")
                    ->orWhere('account_code', 'like', "%{$search}%")
                    ->orWhere('program_code', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($way = $request->query('procurement_way')) {
            $query->where('procurement_way', $way);
        }

        if ($typeId = $request->query('procurement_type_id')) {
            $query->where('procurement_type_id', $typeId);
        }

        if ($ppkId = $request->query('ppk_user_id')) {
            $query->where('ppk_user_id', $ppkId);
        }

        $allowedSorts = ['id', 'package_code', 'name', 'total_pagu', 'status', 'created_at'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true) ? $request->query('sort_by') : 'id';
        $sortDir = strtolower((string) $request->query('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $packages = $query->orderBy($sortBy, $sortDir)->paginate((int) $request->query('per_page', 15));

        return response()->json($packages);
    }

    public function show(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('view', $rupPackage);

        $rupPackage->load([
            'fiscalYear',
            'procurementType',
            'procurementMethod',
            'selfManagedType',
            'ppkUser:id,name,nip,jabatan',
            'kpaUser:id,name,nip,jabatan',
            'creator:id,name,username',
            'budgets.budgetAccount',
            'approvals.user:id,name,username',
            'histories.user:id,name,username',
            'publication',
        ]);

        return response()->json(['data' => $rupPackage]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', RupPackage::class);

        $fyId = $request->attributes->get('fiscal_year_id');
        $validated = $this->validatePackageRequest($request, $fyId);

        try {
            $package = $this->rupService->create($validated, $request->attributes->get('fiscal_year'), $request->user()->id);

            return response()->json([
                'message' => 'Paket RUP berhasil disimpan sebagai draft.',
                'data' => $package,
            ], 201);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function update(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('update', $rupPackage);

        $validated = $this->validatePackageRequest($request, $rupPackage->fiscal_year_id, $rupPackage->id);

        try {
            $updated = $this->rupService->update($rupPackage, $validated, $request->user()->id);

            return response()->json([
                'message' => 'Paket RUP berhasil diperbarui.',
                'data' => $updated,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function destroy(Request $request, RupPackage $rupPackage): JsonResponse
    {
        if ($rupPackage->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Paket tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        Gate::authorize('delete', $rupPackage);

        try {
            $this->rupService->delete($rupPackage, $request->user()->id);

            return response()->json(['message' => 'Draft paket RUP berhasil dihapus.']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function monitoring(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $budgetAgg = BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw(
                'COUNT(*) as total_accounts,
                 COALESCE(SUM(pagu_amount), 0) as total_rka_pagu,
                 COALESCE(SUM(allocated_amount), 0) as total_allocated,
                 COALESCE(SUM(remaining_amount), 0) as total_unallocated,
                 SUM(CASE WHEN allocated_amount > 0 THEN 1 ELSE 0 END) as allocated_accounts_count,
                 SUM(CASE WHEN remaining_amount > 0 THEN 1 ELSE 0 END) as unallocated_accounts_count'
            )->first();

        $totalRka = (float) ($budgetAgg->total_rka_pagu ?? 0);
        $totalAllocated = (float) ($budgetAgg->total_allocated ?? 0);
        $totalUnallocated = (float) ($budgetAgg->total_unallocated ?? 0);

        $rupAgg = RupPackage::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw('COUNT(*) as total_packages, COALESCE(SUM(total_pagu), 0) as total_rup_value')
            ->first();

        $byStatus = RupPackage::query()
            ->where('fiscal_year_id', $fyId)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(total_pagu), 0) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $percentage = $totalRka > 0 ? round(($totalAllocated / $totalRka) * 100, 2) : 0;

        return response()->json([
            'total_rka_pagu' => $totalRka,
            'total_allocated' => $totalAllocated,
            'total_unallocated' => $totalUnallocated,
            'total_rup_value' => (float) ($rupAgg->total_rup_value ?? 0),
            'total_packages' => (int) ($rupAgg->total_packages ?? 0),
            'compilation_percentage' => $percentage,
            'total_budget_accounts' => (int) ($budgetAgg->total_accounts ?? 0),
            'allocated_accounts_count' => (int) ($budgetAgg->allocated_accounts_count ?? 0),
            'unallocated_accounts_count' => (int) ($budgetAgg->unallocated_accounts_count ?? 0),
            'by_status' => $byStatus,
        ]);
    }

    private function validatePackageRequest(Request $request, int $fyId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'package_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('rup_packages', 'package_code')
                    ->where('fiscal_year_id', $fyId)
                    ->ignore($ignoreId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'program_code' => ['nullable', 'string', 'max:20'],
            'activity_code' => ['nullable', 'string', 'max:20'],
            'kro_code' => ['nullable', 'string', 'max:20'],
            'ro_code' => ['nullable', 'string', 'max:20'],
            'component_code' => ['nullable', 'string', 'max:20'],
            'subcomponent_code' => ['nullable', 'string', 'max:20'],
            'account_code' => ['nullable', 'string', 'max:20'],
            'source_of_fund' => ['nullable', 'string', 'max:50'],
            'procurement_way' => ['required', Rule::in(['penyedia', 'swakelola'])],
            'procurement_type_id' => ['required', 'integer', 'exists:procurement_types,id'],
            'procurement_method_id' => ['required', 'integer', 'exists:procurement_methods,id'],
            'self_managed_type_id' => ['nullable', 'integer', 'exists:self_managed_types,id'],
            'volume' => ['nullable', 'numeric', 'min:0.01'],
            'unit' => ['nullable', 'string', 'max:50'],
            'specification' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'selection_schedule' => ['nullable', 'string', 'max:100'],
            'selection_start_date' => ['nullable', 'date'],
            'selection_end_date' => ['nullable', 'date', 'after_or_equal:selection_start_date'],
            'execution_schedule' => ['nullable', 'string', 'max:100'],
            'execution_start_date' => ['nullable', 'date'],
            'execution_end_date' => ['nullable', 'date', 'after_or_equal:execution_start_date'],
            'utilization_schedule' => ['nullable', 'string', 'max:100'],
            'utilization_start_date' => ['nullable', 'date'],
            'utilization_end_date' => ['nullable', 'date', 'after_or_equal:utilization_start_date'],
            'domestic_product_usage' => ['nullable', Rule::in(['ya', 'tidak'])],
            'ppk_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.budget_account_id' => ['required', 'integer', 'exists:budget_accounts,id'],
            'allocations.*.allocated_amount' => ['required', 'numeric', 'min:1'],
            'allocations.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
