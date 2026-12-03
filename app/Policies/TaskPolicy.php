<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;

class TaskPolicy
{
    public function write(User $user, Task $task, Project $project, Workspace $workspace): bool
    {
        return (int) $task->project_id === (int) $project->id && $task->archived_at === null && Gate::forUser($user)->allows('write', [$project, $workspace]);
    }
}
