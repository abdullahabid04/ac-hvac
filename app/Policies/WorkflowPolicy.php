<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workflow;

class WorkflowPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function view(User $user, Workflow $workflow): bool
    {
        return $user->belongsToOrganization($workflow->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function update(User $user, Workflow $workflow): bool
    {
        return $user->belongsToOrganization($workflow->organization_id);
    }

    public function delete(User $user, Workflow $workflow): bool
    {
        return $user->belongsToOrganization($workflow->organization_id);
    }
}
