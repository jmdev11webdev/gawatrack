<?php

namespace App\Policies;

use App\Models\JobOrder;
use App\Models\User;

class JobOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->organization_id !== null;
    }

    public function view(User $user, JobOrder $jobOrder): bool
    {
        return $user->organization_id !== null
            && $user->organization_id === $jobOrder->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->organization?->hasActiveSubscription() ?? false;
    }

    public function update(User $user, JobOrder $jobOrder): bool
    {
        return $user->organization_id !== null
            && $user->organization_id === $jobOrder->organization_id;
    }

    public function delete(User $user, JobOrder $jobOrder): bool
    {
        return $user->isOwner()
            && $user->organization_id !== null
            && $user->organization_id === $jobOrder->organization_id;
    }
}
