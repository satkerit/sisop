<?php

namespace App\Policies;

use App\Enums\RoleEnum;
use App\Models\Sop;
use App\Models\User;

class SopPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('sops.view');
    }

    public function view(User $user, Sop $sop): bool
    {
        if (! $user->can('sops.view') || $sop->trashed()) {
            return false;
        }

        if ($user->isInternal()) {
            return true;
        }

        return $sop->current_version_id !== null;
    }

    public function create(User $user): bool
    {
        return $user->can('sops.create');
    }

    public function update(User $user, Sop $sop): bool
    {
        return $user->can('sops.update') && ! $sop->trashed();
    }

    public function delete(User $user, Sop $sop): bool
    {
        return $user->can('sops.delete') && ! $sop->trashed();
    }

    public function restore(User $user, Sop $sop): bool
    {
        return $user->can('sops.restore') && $sop->trashed();
    }

    public function viewAcknowledgements(User $user, Sop $sop): bool
    {
        return $user->can('sops.acknowledgements.view');
    }

    public function manageAcknowledgementFlag(User $user): bool
    {
        return $user->hasAnyRole([RoleEnum::SuperAdmin->value, RoleEnum::Qa->value]);
    }
}
