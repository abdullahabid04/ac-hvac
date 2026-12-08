<?php

namespace App\Policies;

use App\Models\AcGroup;
use App\Models\User;

class AcGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function view(User $user, AcGroup $group): bool
    {
        return $user->belongsToOrganization($group->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function update(User $user, AcGroup $group): bool
    {
        return $user->belongsToOrganization($group->organization_id);
    }

    public function delete(User $user, AcGroup $group): bool
    {
        return $user->belongsToOrganization($group->organization_id);
    }
}
