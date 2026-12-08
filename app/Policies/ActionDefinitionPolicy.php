<?php

namespace App\Policies;

use App\Models\ActionDefinition;
use App\Models\User;

class ActionDefinitionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function view(User $user, ActionDefinition $action): bool
    {
        return $user->belongsToOrganization($action->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function update(User $user, ActionDefinition $action): bool
    {
        return $user->belongsToOrganization($action->organization_id);
    }

    public function delete(User $user, ActionDefinition $action): bool
    {
        return $user->belongsToOrganization($action->organization_id);
    }
}
