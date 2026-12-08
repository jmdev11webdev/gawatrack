<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->organization_id !== null;
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->organization_id !== null
            && $user->organization_id === $branch->organization_id;
    }

    public function create(User $user): bool
    {
        if (! $user->isOwner()) {
            return false;
        }

        $organization = $user->organization;

        if ($organization === null) {
            return false;
        }

        return $organization->hasActiveSubscription() && $organization->canAddBranch();
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->isOwner()
            && $user->organization_id !== null
            && $user->organization_id === $branch->organization_id;
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->isOwner()
            && $user->organization_id !== null
            && $user->organization_id === $branch->organization_id;
    }
}
