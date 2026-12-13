<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\BudgetAccount;
use App\Models\FiscalYear;
use App\Models\ProcurementMethod;
use App\Models\ProcurementType;
use App\Models\RupHistory;
use App\Models\RupPackage;
use App\Models\RupPackageBudget;
use Illuminate\Support\Facades\DB;

class RupPackageService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function create(array $data, FiscalYear $fiscalYear, int $userId): RupPackage
    {
        $this->validateProcurementRules($data);
        $allocations = $this->normalizeAllocations($data['allocations']);

        return DB::transaction(function () use ($data, $allocations, $fiscalYear, $userId) {
            $budgetIds = collect($allocations)->pluck('budget_account_id')->sort()->values()->all();
            $lockedAccounts = BudgetAccount::query()
                ->whereIn('id', $budgetIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalPagu = 0.0;
            $primaryAccount = null;

            foreach ($allocations as $alloc) {
                /** @var BudgetAccount|null $account */
                $account = $lockedAccounts->get($alloc['budget_account_id']);
                if (! $account || $account->fiscal_year_id !== $fiscalYear->id || ! $account->is_active) {
                    throw new \RuntimeException('Sumber anggaran tidak valid atau bukan milik tahun anggaran aktif.');
                }

                if ($alloc['allocated_amount'] > (float) $account->remaining_amount) {
                    throw new \RuntimeException(
                        "Alokasi pada akun {$account->account_code} ({$account->description}) melebihi sisa pagu tersedia (Rp"
                        . number_format((float) $account->remaining_amount, 0, ',', '.') . ').'
                    );
                }

                $newAllocated = round((float) $account->allocated_amount + $alloc['allocated_amount'], 2);
                $newRemaining = round((float) $account->pagu_amount - $newAllocated, 2);

                $account->update([
                    'allocated_amount' => $newAllocated,
                    'remaining_amount' => $newRemaining,
                ]);

                $totalPagu = round($totalPagu + $alloc['allocated_amount'], 2);
                $primaryAccount ??= $account;
            }

            $packageCode = ! empty($data['package_code'])
                ? trim((string) $data['package_code'])
                : $this->generatePackageCode($fiscalYear);

            $package = RupPackage::create([
                'fiscal_year_id' => $fiscalYear->id,
                'package_code' => $packageCode,
                'name' => $data['name'],
                'program_code' => $data['program_code'] ?? $primaryAccount->program_code,
                'activity_code' => $data['activity_code'] ?? $primaryAccount->activity_code,
                'kro_code' => $data['kro_code'] ?? $primaryAccount->kro_code,
                'ro_code' => $data['ro_code'] ?? $primaryAccount->ro_code,
                'component_code' => $data['component_code'] ?? $primaryAccount->component_code,
                'subcomponent_code' => $data['subcomponent_code'] ?? $primaryAccount->subcomponent_code,
                'account_code' => $data['account_code'] ?? $primaryAccount->account_code,
                'source_of_fund' => $data['source_of_fund'] ?? $primaryAccount->source_of_fund_code,
                'procurement_way' => $data['procurement_way'],
                'procurement_type_id' => $data['procurement_type_id'],
                'procurement_method_id' => $data['procurement_method_id'],
                'self_managed_type_id' => $data['procurement_way'] === 'swakelola' ? ($data['self_managed_type_id'] ?? null) : null,
                'total_pagu' => $totalPagu,
                'volume' => $data['volume'] ?? 1,
                'unit' => $data['unit'] ?? $primaryAccount->unit,
                'specification' => $data['specification'] ?? null,
                'location' => $data['location'] ?? null,
                'selection_start_date' => $data['selection_start_date'] ?? null,
                'selection_end_date' => $data['selection_end_date'] ?? null,
                'selection_schedule' => $this->formatScheduleRange($data['selection_start_date'] ?? null, $data['selection_end_date'] ?? null, $data['selection_schedule'] ?? null),
                'execution_start_date' => $data['execution_start_date'] ?? null,
                'execution_end_date' => $data['execution_end_date'] ?? null,
                'execution_schedule' => $this->formatScheduleRange($data['execution_start_date'] ?? null, $data['execution_end_date'] ?? null, $data['execution_schedule'] ?? null),
                'utilization_start_date' => $data['utilization_start_date'] ?? null,
                'utilization_end_date' => $data['utilization_end_date'] ?? null,
                'utilization_schedule' => $this->formatScheduleRange($data['utilization_start_date'] ?? null, $data['utilization_end_date'] ?? null, $data['utilization_schedule'] ?? null),
                'domestic_product_usage' => $data['domestic_product_usage'] ?? 'ya',
                'ppk_user_id' => $data['ppk_user_id'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
                'status' => RupPackage::STATUS_DRAFT,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($allocations as $alloc) {
                RupPackageBudget::create([
                    'rup_package_id' => $package->id,
                    'budget_account_id' => $alloc['budget_account_id'],
                    'fiscal_year_id' => $fiscalYear->id,
                    'allocated_amount' => $alloc['allocated_amount'],
                    'notes' => $alloc['notes'] ?? null,
                ]);
            }

            $package->load(['budgets.budgetAccount', 'procurementType', 'procurementMethod', 'selfManagedType', 'ppkUser']);

            RupHistory::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $fiscalYear->id,
                'user_id' => $userId,
                'version' => 1,
                'change_type' => 'created',
                'snapshot_before' => null,
                'snapshot_after' => $package->toArray(),
                'notes' => 'Pembuatan draft paket RUP',
            ]);

            $this->auditLog->log(
                'rup_packages',
                'created',
                "Membuat paket RUP {$package->package_code} - {$package->name} (Rp" . number_format((float) $package->total_pagu, 0, ',', '.') . ')',
                $fiscalYear->id,
                $userId,
                RupPackage::class,
                $package->id,
                ['total_pagu' => $package->total_pagu]
            );

            return $package;
        });
    }

    public function update(RupPackage $package, array $data, int $userId): RupPackage
    {
        if (! $package->isEditableByTeam()) {
            throw new \RuntimeException('Paket yang sedang dalam proses persetujuan atau sudah disetujui tidak dapat diedit langsung.');
        }

        $this->validateProcurementRules($data);
        $allocations = $this->normalizeAllocations($data['allocations']);

        return DB::transaction(function () use ($package, $data, $allocations, $userId) {
            $beforeSnapshot = $package->load('budgets')->toArray();

            $oldBudgets = $package->budgets()->get();
            $allAccountIds = collect($allocations)->pluck('budget_account_id')
                ->merge($oldBudgets->pluck('budget_account_id'))
                ->unique()
                ->sort()
                ->values()
                ->all();

            $lockedAccounts = BudgetAccount::query()
                ->whereIn('id', $allAccountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Release previous allocations first in memory & DB
            foreach ($oldBudgets as $old) {
                $acc = $lockedAccounts->get($old->budget_account_id);
                if ($acc) {
                    $releasedAllocated = max(0, round((float) $acc->allocated_amount - (float) $old->allocated_amount, 2));
                    $acc->allocated_amount = $releasedAllocated;
                    $acc->remaining_amount = round((float) $acc->pagu_amount - $releasedAllocated, 2);
                    $acc->save();
                }
            }

            $package->budgets()->delete();

            $totalPagu = 0.0;
            $primaryAccount = null;

            foreach ($allocations as $alloc) {
                /** @var BudgetAccount|null $acc */
                $acc = $lockedAccounts->get($alloc['budget_account_id']);
                if (! $acc || $acc->fiscal_year_id !== $package->fiscal_year_id || ! $acc->is_active) {
                    throw new \RuntimeException('Sumber anggaran tidak valid untuk tahun anggaran paket ini.');
                }

                if ($alloc['allocated_amount'] > (float) $acc->remaining_amount) {
                    throw new \RuntimeException(
                        "Alokasi pada akun {$acc->account_code} melebihi sisa pagu tersedia (Rp"
                        . number_format((float) $acc->remaining_amount, 0, ',', '.') . ').'
                    );
                }

                $acc->allocated_amount = round((float) $acc->allocated_amount + $alloc['allocated_amount'], 2);
                $acc->remaining_amount = round((float) $acc->pagu_amount - (float) $acc->allocated_amount, 2);
                $acc->save();

                RupPackageBudget::create([
                    'rup_package_id' => $package->id,
                    'budget_account_id' => $acc->id,
                    'fiscal_year_id' => $package->fiscal_year_id,
                    'allocated_amount' => $alloc['allocated_amount'],
                    'notes' => $alloc['notes'] ?? null,
                ]);

                $totalPagu = round($totalPagu + $alloc['allocated_amount'], 2);
                $primaryAccount ??= $acc;
            }

            $package->update([
                'package_code' => ! empty($data['package_code']) ? trim((string) $data['package_code']) : $package->package_code,
                'name' => $data['name'],
                'program_code' => $data['program_code'] ?? $primaryAccount->program_code,
                'activity_code' => $data['activity_code'] ?? $primaryAccount->activity_code,
                'kro_code' => $data['kro_code'] ?? $primaryAccount->kro_code,
                'ro_code' => $data['ro_code'] ?? $primaryAccount->ro_code,
                'component_code' => $data['component_code'] ?? $primaryAccount->component_code,
                'subcomponent_code' => $data['subcomponent_code'] ?? $primaryAccount->subcomponent_code,
                'account_code' => $data['account_code'] ?? $primaryAccount->account_code,
                'source_of_fund' => $data['source_of_fund'] ?? $primaryAccount->source_of_fund_code,
                'procurement_way' => $data['procurement_way'],
                'procurement_type_id' => $data['procurement_type_id'],
                'procurement_method_id' => $data['procurement_method_id'],
                'self_managed_type_id' => $data['procurement_way'] === 'swakelola' ? ($data['self_managed_type_id'] ?? null) : null,
                'total_pagu' => $totalPagu,
                'volume' => $data['volume'] ?? $package->volume,
                'unit' => $data['unit'] ?? $package->unit,
                'specification' => $data['specification'] ?? null,
                'location' => $data['location'] ?? null,
                'selection_start_date' => $data['selection_start_date'] ?? null,
                'selection_end_date' => $data['selection_end_date'] ?? null,
                'selection_schedule' => $this->formatScheduleRange($data['selection_start_date'] ?? null, $data['selection_end_date'] ?? null, $data['selection_schedule'] ?? null),
                'execution_start_date' => $data['execution_start_date'] ?? null,
                'execution_end_date' => $data['execution_end_date'] ?? null,
                'execution_schedule' => $this->formatScheduleRange($data['execution_start_date'] ?? null, $data['execution_end_date'] ?? null, $data['execution_schedule'] ?? null),
                'utilization_start_date' => $data['utilization_start_date'] ?? null,
                'utilization_end_date' => $data['utilization_end_date'] ?? null,
                'utilization_schedule' => $this->formatScheduleRange($data['utilization_start_date'] ?? null, $data['utilization_end_date'] ?? null, $data['utilization_schedule'] ?? null),
                'domestic_product_usage' => $data['domestic_product_usage'] ?? ($package->domestic_product_usage ?: 'ya'),
                'ppk_user_id' => $data['ppk_user_id'] ?? $package->ppk_user_id,
                'updated_by' => $userId,
                'notes' => $data['notes'] ?? null,
            ]);

            $package->load(['budgets.budgetAccount', 'procurementType', 'procurementMethod', 'selfManagedType', 'ppkUser']);

            $nextVersion = ((int) $package->histories()->max('version')) + 1;
            RupHistory::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $userId,
                'version' => $nextVersion,
                'change_type' => 'updated',
                'snapshot_before' => $beforeSnapshot,
                'snapshot_after' => $package->toArray(),
                'notes' => 'Pembaruan paket RUP',
            ]);

            $this->auditLog->log(
                'rup_packages',
                'updated',
                "Memperbarui paket RUP {$package->package_code} (Rp" . number_format((float) $package->total_pagu, 0, ',', '.') . ')',
                $package->fiscal_year_id,
                $userId,
                RupPackage::class,
                $package->id,
                ['total_pagu' => $package->total_pagu]
            );

            return $package;
        });
    }

    public function delete(RupPackage $package, int $userId): void
    {
        if ($package->status !== RupPackage::STATUS_DRAFT) {
            throw new \RuntimeException('Hanya paket berstatus Draft yang dapat dihapus.');
        }

        DB::transaction(function () use ($package, $userId) {
            $budgets = $package->budgets()->get();
            $accountIds = $budgets->pluck('budget_account_id')->sort()->values()->all();

            if (! empty($accountIds)) {
                $locked = BudgetAccount::query()->whereIn('id', $accountIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                foreach ($budgets as $b) {
                    $acc = $locked->get($b->budget_account_id);
                    if ($acc) {
                        $acc->allocated_amount = max(0, round((float) $acc->allocated_amount - (float) $b->allocated_amount, 2));
                        $acc->remaining_amount = round((float) $acc->pagu_amount - (float) $acc->allocated_amount, 2);
                        $acc->save();
                    }
                }
            }

            $package->budgets()->delete();
            $package->delete();

            $this->auditLog->log(
                'rup_packages',
                'deleted',
                "Menghapus draft paket RUP {$package->package_code}",
                $package->fiscal_year_id,
                $userId,
                RupPackage::class,
                $package->id
            );
        });
    }

    private function normalizeAllocations(array $allocations): array
    {
        $allowMulti = (bool) AppSetting::getValue('allow_multi_budget_per_package', config('sirup.allow_multi_budget_per_package', true));
        if (! $allowMulti && count($allocations) > 1) {
            throw new \RuntimeException('Konfigurasi sistem saat ini hanya mengizinkan satu sumber anggaran per paket RUP.');
        }

        $seenIds = [];
        $normalized = [];

        foreach ($allocations as $row) {
            $id = (int) $row['budget_account_id'];
            $amount = round((float) $row['allocated_amount'], 2);

            if (isset($seenIds[$id])) {
                throw new \RuntimeException('Sumber anggaran ganda terdeteksi dalam paket yang sama.');
            }
            if ($amount <= 0) {
                throw new \RuntimeException('Nominal alokasi anggaran harus lebih besar dari 0.');
            }

            $seenIds[$id] = true;
            $normalized[] = [
                'budget_account_id' => $id,
                'allocated_amount' => $amount,
                'notes' => $row['notes'] ?? null,
            ];
        }

        return $normalized;
    }

    private function validateProcurementRules(array $data): void
    {
        $type = ProcurementType::findOrFail($data['procurement_type_id']);
        $method = ProcurementMethod::findOrFail($data['procurement_method_id']);

        if ($data['procurement_way'] === 'swakelola') {
            if (empty($data['self_managed_type_id'])) {
                throw new \RuntimeException('Tipe swakelola wajib dipilih untuk cara pengadaan Swakelola.');
            }
            if (! in_array($method->procurement_way, ['swakelola', 'both'], true)) {
                throw new \RuntimeException("Metode pemilihan '{$method->name}' tidak berlaku untuk Swakelola.");
            }
        } else {
            if (! in_array($method->procurement_way, ['penyedia', 'both'], true)) {
                throw new \RuntimeException("Metode pemilihan '{$method->name}' tidak berlaku untuk Penyedia.");
            }
            $allowedTypes = $method->allowed_type_codes ?? [];
            if (! empty($allowedTypes) && ! in_array($type->code, $allowedTypes, true)) {
                throw new \RuntimeException("Metode pemilihan '{$method->name}' tidak sesuai untuk jenis pengadaan '{$type->name}'.");
            }
        }
    }

    private function generatePackageCode(FiscalYear $fiscalYear): string
    {
        $prefix = "RUP-{$fiscalYear->year}-";
        $latest = RupPackage::withTrashed()
            ->where('fiscal_year_id', $fiscalYear->id)
            ->where('package_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('package_code');

        $nextNum = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $nextNum = ((int) $matches[1]) + 1;
        }

        return $prefix . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
    }

    private function formatScheduleRange(?string $startDate, ?string $endDate, ?string $fallback): ?string
    {
        if ($startDate && $endDate) {
            return date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate));
        }
        if ($startDate) {
            return date('d/m/Y', strtotime($startDate));
        }

        return $fallback;
    }
}
