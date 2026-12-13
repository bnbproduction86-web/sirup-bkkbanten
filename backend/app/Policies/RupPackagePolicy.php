<?php

namespace App\Policies;

use App\Models\RupPackage;
use App\Models\User;

class RupPackagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('rup.view');
    }

    public function view(User $user, RupPackage $package): bool
    {
        if (! $user->can('rup.view')) {
            return false;
        }

        if ($user->hasRole('PPK') && ! $user->hasRole('Superadmin')) {
            return $package->ppk_user_id === $user->id;
        }

        if ($user->hasRole('KPA') && ! $user->hasRole('Superadmin')) {
            return in_array($package->status, [
                RupPackage::STATUS_APPROVED_PPK,
                RupPackage::STATUS_SUBMITTED_TO_KPA,
                RupPackage::STATUS_REVISION_KPA,
                RupPackage::STATUS_APPROVED_KPA,
                RupPackage::STATUS_READY_FOR_PUBLICATION,
            ], true);
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('rup.create');
    }

    public function update(User $user, RupPackage $package): bool
    {
        if (! $user->can('rup.update')) {
            return false;
        }

        if (! $package->isEditableByTeam()) {
            return false;
        }

        return $user->hasRole('Superadmin') || $package->created_by === $user->id || $user->hasRole('Tim Kerja');
    }

    public function delete(User $user, RupPackage $package): bool
    {
        if (! $user->can('rup.create') && ! $user->hasRole('Superadmin')) {
            return false;
        }

        return $package->status === RupPackage::STATUS_DRAFT;
    }

    public function submit(User $user, RupPackage $package): bool
    {
        return $user->can('rup.submit') && $package->isEditableByTeam();
    }

    public function approvePpk(User $user, RupPackage $package): bool
    {
        if (! $user->can('rup.approve_ppk')) {
            return false;
        }

        if ($package->status !== RupPackage::STATUS_SUBMITTED_TO_PPK) {
            return false;
        }

        if ($user->hasRole('Superadmin')) {
            return true;
        }

        return $package->ppk_user_id === $user->id;
    }

    public function revisePpk(User $user, RupPackage $package): bool
    {
        if (! $user->can('rup.revise_ppk')) {
            return false;
        }

        if ($package->status !== RupPackage::STATUS_SUBMITTED_TO_PPK) {
            return false;
        }

        if ($user->hasRole('Superadmin')) {
            return true;
        }

        return $package->ppk_user_id === $user->id;
    }

    public function approveKpa(User $user, RupPackage $package): bool
    {
        return $user->can('rup.approve_kpa')
            && $package->status === RupPackage::STATUS_SUBMITTED_TO_KPA;
    }

    public function reviseKpa(User $user, RupPackage $package): bool
    {
        return $user->can('rup.revise_kpa')
            && $package->status === RupPackage::STATUS_SUBMITTED_TO_KPA;
    }
}
