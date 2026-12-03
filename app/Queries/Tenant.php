<?php

namespace App\Queries;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class Tenant
{
    /** @return Builder<Workspace> */
    public function workspaces(User $user): Builder
    {
        return Workspace::query()->whereIn('id', DB::table('workspace_members')->where('user_id', $user->id)->select('workspace_id'));
    }

    public function workspace(User $user, int $id, bool $lock = false): Workspace
    {
        $query = $this->workspaces($user)->whereKey($id);

        return $this->visibleWorkspace($user, $lock ? $query->lockForUpdate() : $query);
    }

    public function workspaceForProjectWrite(User $user, int $id): Workspace
    {
        // Keep workspace permission/archive changes exclusive, while allowing
        // transactions for separate projects to share this parent lock.
        $query = $this->workspaces($user)->whereKey($id)->sharedLock();

        return $this->visibleWorkspace($user, $query);
    }

    /** @param Builder<Workspace> $query */
    private function visibleWorkspace(User $user, Builder $query): Workspace
    {
        $workspace = $query->firstOrFail();
        // Recheck membership after acquiring a lock, including after waiting on a revocation.
        abort_unless(Gate::forUser($user)->allows('view', $workspace), 404);

        return $workspace;
    }

    /** @return Builder<Project> */
    public function projects(User $user, Workspace $workspace): Builder
    {
        $query = $workspace->projects()->getQuery();

        if (! in_array($workspace->roleFor($user->id), ['owner', 'admin'], true)) {
            $query->whereIn('id', DB::table('project_members')->where('user_id', $user->id)->select('project_id'));
        }

        return $query;
    }

    public function project(User $user, Workspace $workspace, int $id, bool $lock = false): Project
    {
        $query = $this->projects($user, $workspace)->whereKey($id);
        $project = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        abort_unless(Gate::forUser($user)->allows('view', [$project, $workspace]), 404);

        return $project;
    }
}
