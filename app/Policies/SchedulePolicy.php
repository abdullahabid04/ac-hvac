<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;

class SchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function view(User $user, Schedule $schedule): bool
    {
        return $user->belongsToOrganization($schedule->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->currentOrganization() !== null;
    }

    public function update(User $user, Schedule $schedule): bool
    {
        return $user->belongsToOrganization($schedule->organization_id);
    }

    public function run(User $user, Schedule $schedule): bool
    {
        return $user->belongsToOrganization($schedule->organization_id);
    }

    public function delete(User $user, Schedule $schedule): bool
    {
        return $user->belongsToOrganization($schedule->organization_id);
    }
}
