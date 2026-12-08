<?php

namespace App\Policies;

use App\Models\ExecutionRun;
use App\Models\User;

class ExecutionRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function view(User $user, ExecutionRun $run): bool
    {
        return $user->belongsToOrganization($run->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function cancel(User $user, ExecutionRun $run): bool
    {
        return $user->belongsToOrganization($run->organization_id);
    }

    public function retry(User $user, ExecutionRun $run): bool
    {
        return $user->belongsToOrganization($run->organization_id);
    }
}
