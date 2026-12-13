<?php

namespace App\Services;

use App\Models\RupApproval;
use App\Models\RupHistory;
use App\Models\RupPackage;
use App\Models\RupPublication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ApprovalWorkflowService
{
    public function __construct(
        private readonly AuditLogService $auditLog,
        private readonly SirupLkppService $sirupLkppService
    ) {
    }

    public function submitToPpk(RupPackage $package, User $user, ?string $notes = null): RupPackage
    {
        if (! $package->isEditableByTeam()) {
            throw new \RuntimeException('Hanya paket berstatus Draft atau Revisi yang dapat diajukan ke PPK.');
        }

        if (! $package->ppk_user_id) {
            throw new \RuntimeException('Identitas PPK wajib ditentukan sebelum paket diajukan.');
        }

        if ($package->budgets()->count() === 0 || (float) $package->total_pagu <= 0) {
            throw new \RuntimeException('Paket RUP harus memiliki alokasi anggaran lebih dari 0 sebelum diajukan.');
        }

        return DB::transaction(function () use ($package, $user, $notes) {
            $fromStatus = $package->status;
            $action = $fromStatus === RupPackage::STATUS_DRAFT ? 'submit' : 'resubmit';

            $package->update([
                'status' => RupPackage::STATUS_SUBMITTED_TO_PPK,
                'submitted_at' => now(),
                'revision_note' => null,
                'updated_by' => $user->id,
            ]);

            $roleName = $user->getRoleNames()->first() ?? 'Tim Kerja';
            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => $action,
                'from_status' => $fromStatus,
                'to_status' => RupPackage::STATUS_SUBMITTED_TO_PPK,
                'notes' => $notes ?? 'Pengajuan paket RUP kepada PPK',
                'acted_at' => now(),
            ]);

            $this->recordHistory($package, $user->id, $action, $fromStatus, RupPackage::STATUS_SUBMITTED_TO_PPK, $notes);

            $this->auditLog->log(
                'rup_approvals',
                $action,
                "Mengajukan paket {$package->package_code} ke PPK",
                $package->fiscal_year_id,
                $user->id,
                RupPackage::class,
                $package->id,
                ['from_status' => $fromStatus, 'to_status' => RupPackage::STATUS_SUBMITTED_TO_PPK]
            );

            return $package->fresh();
        });
    }

    public function approveByPpk(RupPackage $package, User $user, ?string $notes = null): RupPackage
    {
        if ($package->status !== RupPackage::STATUS_SUBMITTED_TO_PPK) {
            throw new \RuntimeException('Paket tidak berada pada tahap menunggu pemeriksaan PPK.');
        }

        return DB::transaction(function () use ($package, $user, $notes) {
            $now = now();
            $roleName = $user->getRoleNames()->first() ?? 'PPK';

            // Stage 1: Disetujui PPK
            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => 'approve',
                'from_status' => RupPackage::STATUS_SUBMITTED_TO_PPK,
                'to_status' => RupPackage::STATUS_APPROVED_PPK,
                'notes' => $notes ?? 'Disetujui oleh PPK',
                'acted_at' => $now,
            ]);

            // Stage 2: Diteruskan ke KPA secara berurutan
            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => 'forward_to_kpa',
                'from_status' => RupPackage::STATUS_APPROVED_PPK,
                'to_status' => RupPackage::STATUS_SUBMITTED_TO_KPA,
                'notes' => 'Diteruskan kepada KPA untuk pemeriksaan akhir',
                'acted_at' => $now,
            ]);

            $package->update([
                'status' => RupPackage::STATUS_SUBMITTED_TO_KPA,
                'approved_ppk_at' => $now,
                'revision_note' => null,
                'updated_by' => $user->id,
            ]);

            $this->recordHistory($package, $user->id, 'approve_ppk', RupPackage::STATUS_SUBMITTED_TO_PPK, RupPackage::STATUS_SUBMITTED_TO_KPA, $notes);

            $this->auditLog->log(
                'rup_approvals',
                'approve_ppk',
                "PPK menyetujui paket {$package->package_code} dan meneruskan ke KPA",
                $package->fiscal_year_id,
                $user->id,
                RupPackage::class,
                $package->id,
                ['notes' => $notes]
            );

            return $package->fresh();
        });
    }

    public function reviseByPpk(RupPackage $package, User $user, string $notes): RupPackage
    {
        if ($package->status !== RupPackage::STATUS_SUBMITTED_TO_PPK) {
            throw new \RuntimeException('Paket tidak berada pada tahap menunggu pemeriksaan PPK.');
        }

        return DB::transaction(function () use ($package, $user, $notes) {
            $roleName = $user->getRoleNames()->first() ?? 'PPK';

            $package->update([
                'status' => RupPackage::STATUS_REVISION_PPK,
                'revision_note' => $notes,
                'updated_by' => $user->id,
            ]);

            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => 'reject_revision',
                'from_status' => RupPackage::STATUS_SUBMITTED_TO_PPK,
                'to_status' => RupPackage::STATUS_REVISION_PPK,
                'notes' => $notes,
                'acted_at' => now(),
            ]);

            $this->recordHistory($package, $user->id, 'revise_ppk', RupPackage::STATUS_SUBMITTED_TO_PPK, RupPackage::STATUS_REVISION_PPK, $notes);

            $this->auditLog->log(
                'rup_approvals',
                'revise_ppk',
                "PPK mengembalikan paket {$package->package_code} untuk revisi",
                $package->fiscal_year_id,
                $user->id,
                RupPackage::class,
                $package->id,
                ['notes' => $notes]
            );

            return $package->fresh();
        });
    }

    public function approveByKpa(RupPackage $package, User $user, ?string $notes = null): RupPackage
    {
        if ($package->status !== RupPackage::STATUS_SUBMITTED_TO_KPA) {
            throw new \RuntimeException('Paket tidak berada pada tahap menunggu persetujuan KPA.');
        }

        return DB::transaction(function () use ($package, $user, $notes) {
            $now = now();
            $roleName = $user->getRoleNames()->first() ?? 'KPA';

            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => 'approve',
                'from_status' => RupPackage::STATUS_SUBMITTED_TO_KPA,
                'to_status' => RupPackage::STATUS_APPROVED_KPA,
                'notes' => $notes ?? 'Disetujui oleh KPA',
                'acted_at' => $now,
            ]);

            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => 'mark_ready_publication',
                'from_status' => RupPackage::STATUS_APPROVED_KPA,
                'to_status' => RupPackage::STATUS_READY_FOR_PUBLICATION,
                'notes' => 'Paket disetujui KPA dan siap dipublikasikan ke SiRUP LKPP',
                'acted_at' => $now,
            ]);

            $package->update([
                'status' => RupPackage::STATUS_READY_FOR_PUBLICATION,
                'kpa_user_id' => $user->id,
                'approved_kpa_at' => $now,
                'revision_note' => null,
                'updated_by' => $user->id,
            ]);

            // Prepare SiRUP LKPP integration record separately (never auto-marks as published!)
            $this->sirupLkppService->preparePackage($package->fresh());

            $this->recordHistory($package, $user->id, 'approve_kpa', RupPackage::STATUS_SUBMITTED_TO_KPA, RupPackage::STATUS_READY_FOR_PUBLICATION, $notes);

            $this->auditLog->log(
                'rup_approvals',
                'approve_kpa',
                "KPA menyetujui paket {$package->package_code} (status: Siap Publikasi)",
                $package->fiscal_year_id,
                $user->id,
                RupPackage::class,
                $package->id,
                ['notes' => $notes]
            );

            return $package->fresh();
        });
    }

    public function reviseByKpa(RupPackage $package, User $user, string $notes): RupPackage
    {
        if ($package->status !== RupPackage::STATUS_SUBMITTED_TO_KPA) {
            throw new \RuntimeException('Paket tidak berada pada tahap menunggu persetujuan KPA.');
        }

        return DB::transaction(function () use ($package, $user, $notes) {
            $roleName = $user->getRoleNames()->first() ?? 'KPA';

            $package->update([
                'status' => RupPackage::STATUS_REVISION_KPA,
                'revision_note' => $notes,
                'updated_by' => $user->id,
            ]);

            RupApproval::create([
                'rup_package_id' => $package->id,
                'fiscal_year_id' => $package->fiscal_year_id,
                'user_id' => $user->id,
                'role_name' => $roleName,
                'action' => 'reject_revision',
                'from_status' => RupPackage::STATUS_SUBMITTED_TO_KPA,
                'to_status' => RupPackage::STATUS_REVISION_KPA,
                'notes' => $notes,
                'acted_at' => now(),
            ]);

            $this->recordHistory($package, $user->id, 'revise_kpa', RupPackage::STATUS_SUBMITTED_TO_KPA, RupPackage::STATUS_REVISION_KPA, $notes);

            $this->auditLog->log(
                'rup_approvals',
                'revise_kpa',
                "KPA mengembalikan paket {$package->package_code} untuk revisi",
                $package->fiscal_year_id,
                $user->id,
                RupPackage::class,
                $package->id,
                ['notes' => $notes]
            );

            return $package->fresh();
        });
    }

    private function recordHistory(RupPackage $package, int $userId, string $changeType, string $fromStatus, string $toStatus, ?string $notes): void
    {
        $nextVersion = ((int) $package->histories()->max('version')) + 1;
        RupHistory::create([
            'rup_package_id' => $package->id,
            'fiscal_year_id' => $package->fiscal_year_id,
            'user_id' => $userId,
            'version' => $nextVersion,
            'change_type' => $changeType,
            'snapshot_before' => ['status' => $fromStatus],
            'snapshot_after' => ['status' => $toStatus],
            'notes' => $notes,
        ]);
    }
}
