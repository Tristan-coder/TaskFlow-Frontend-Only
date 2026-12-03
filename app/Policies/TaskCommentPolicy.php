<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;

class TaskCommentPolicy
{
    public function change(User $user, TaskComment $comment, Task $task, Project $project, Workspace $workspace): bool
    {
        return (int) $comment->task_id === (int) $task->id && (int) $comment->user_id === $user->id
            && Gate::forUser($user)->allows('write', [$task, $project, $workspace]);
    }
}
