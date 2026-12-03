<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

class ProjectPolicy
{
    private function role(User $user, Project $project, Workspace $workspace): ?string
    {
        if ((int) $project->workspace_id !== (int) $workspace->id || ($role = $workspace->roleFor($user->id)) === null) {
            return null;
        }

        return in_array($role, ['owner', 'admin'], true) ? $role : DB::table('project_members')->where('project_id', $project->id)->where('user_id', $user->id)->value('role');
    }

    public function view(User $user, Project $project, Workspace $workspace): bool
    {
        return $this->role($user, $project, $workspace) !== null;
    }

    public function write(User $user, Project $project, Workspace $workspace): bool
    {
        return $workspace->archived_at === null && $project->archived_at === null && $this->view($user, $project, $workspace);
    }

    public function manage(User $user, Project $project, Workspace $workspace): bool
    {
        return $workspace->archived_at === null && $project->archived_at === null && in_array($this->role($user, $project, $workspace), ['owner', 'admin', 'manager'], true);
    }
}
