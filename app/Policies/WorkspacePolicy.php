<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user->id) !== null;
    }

    public function own(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user->id) === 'owner';
    }

    public function manage(User $user, Workspace $workspace): bool
    {
        return $workspace->archived_at === null && in_array($workspace->roleFor($user->id), ['owner', 'admin'], true);
    }
}
