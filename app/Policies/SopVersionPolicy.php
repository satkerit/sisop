<?php

namespace App\Policies;

use App\Models\SopVersion;
use App\Models\User;

class SopVersionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('versions.view');
    }

    public function view(User $user, SopVersion $version): bool
    {
        if (! $user->can('versions.view')) {
            return false;
        }

        return $this->canSeeVersion($user, $version);
    }

    public function create(User $user): bool
    {
        return $user->can('versions.create');
    }

    public function update(User $user, SopVersion $version): bool
    {
        return $user->can('versions.update');
    }

    public function delete(User $user, SopVersion $version): bool
    {
        return $user->can('versions.delete');
    }

    public function submit(User $user, SopVersion $version): bool
    {
        return $user->can('versions.submit');
    }

    public function approve(User $user, SopVersion $version): bool
    {
        return $user->can('versions.approve');
    }

    public function reject(User $user, SopVersion $version): bool
    {
        return $user->can('versions.reject');
    }

    public function publish(User $user, SopVersion $version): bool
    {
        return $user->can('versions.publish');
    }

    public function archive(User $user, SopVersion $version): bool
    {
        return $user->can('versions.archive');
    }

    public function download(User $user, SopVersion $version): bool
    {
        if (! $user->can('versions.download')) {
            return false;
        }

        return $this->canSeeVersion($user, $version);
    }

    public function acknowledge(User $user, SopVersion $version): bool
    {
        return $user->can('sops.acknowledge');
    }

    /**
     * Viewer hanya boleh mengakses versi published/archived; role internal boleh semua
     * versi selama SOP induknya tidak dihapus.
     */
    private function canSeeVersion(User $user, SopVersion $version): bool
    {
        $version->loadMissing('sop');

        if ($version->sop === null || $version->sop->trashed()) {
            return false;
        }

        if ($user->isInternal()) {
            return true;
        }

        return $version->approval_status->isVisibleToViewer();
    }
}
