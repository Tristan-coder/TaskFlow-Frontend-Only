<?php

namespace App\Actions\TaskFlow;

use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Memberships
{
    public function setWorkspace(Workspace $workspace, int $user, string $role): void
    {
        $this->put('workspace_members', ['workspace_id' => $workspace->id, 'user_id' => $user], ['role' => $role]);
    }

    public function setProject(Project $project, int $user, string $role): void
    {
        $this->put('project_members', ['project_id' => $project->id, 'user_id' => $user], ['workspace_id' => $project->workspace_id, 'role' => $role]);
    }

    /**
     * @param  non-empty-array<non-empty-string, int>  $ids
     * @param  array<non-empty-string, mixed>  $values
     */
    private function put(string $table, array $ids, array $values): void
    {
        DB::table($table)->upsert([$ids + $values + ['created_at' => now(), 'updated_at' => now()]], array_keys($ids), [...array_keys($values), 'updated_at']);
    }

    public function removeWorkspace(Workspace $workspace, int $user): void
    {
        abort_if((int) $workspace->owner_id === $user, 403);
        $projects = DB::table('project_members')->where('workspace_id', $workspace->id)->where('user_id', $user);
        $this->unassign($user, (clone $projects)->select('project_id'));
        $projects->delete();
        DB::table('workspace_members')->where('workspace_id', $workspace->id)->where('user_id', $user)->delete();
    }

    public function removeProject(Project $project, int $user): void
    {
        $this->unassign($user, DB::table('projects')->where('id', $project->id)->select('id'));
        DB::table('project_members')->where('project_id', $project->id)->where('user_id', $user)->delete();
    }

    private function unassign(int $user, Builder $projects): void
    {
        DB::table('tasks')->whereIn('project_id', $projects)->where('assigned_to', $user)->update([
            'assigned_to' => null, 'version' => DB::raw('version + 1'), 'updated_at' => now(),
        ]);
    }
}
