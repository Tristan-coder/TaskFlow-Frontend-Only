<?php

namespace App\Actions\TaskFlow;

use App\Jobs\DeliverAssignment;
use App\Jobs\DeliverTaskUpdate;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class TaskAlerts
{
    public const DETAILS = 'taskflow.task-details';

    public const STATUS = 'taskflow.task-status';

    public const COMMENT = 'taskflow.task-comment';

    public const DEADLINE = 'taskflow.task-deadline';

    public const LABELS = [
        DeliverAssignment::class => 'Assigned to you',
        self::DETAILS => 'Task details updated',
        self::STATUS => 'Task status changed',
        self::COMMENT => 'New comment',
        self::DEADLINE => 'Deadline reminder',
    ];

    public function notifyAssignee(string $type, int $actor, int $event, Workspace $workspace, Project $project, Task $task): void
    {
        if ($task->assigned_to === null || (int) $task->assigned_to === $actor) {
            return;
        }

        // Keep the database queue write inside the task's PostgreSQL transaction.
        DeliverTaskUpdate::dispatch($type, $event, (int) $task->assigned_to, $workspace->id, $project->id, $task->id)
            ->onConnection('database')->beforeCommit();
    }

    /** @return array<string, mixed> */
    public function row(string $type, string $key, int $recipient, int $workspace, int $project, int $task, ?string $dueDate = null): array
    {
        return [
            'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "$type:$key:$recipient")->toString(),
            'type' => $type,
            'notifiable_type' => User::class,
            'notifiable_id' => $recipient,
            'data' => json_encode(['workspace' => $workspace, 'project' => $project, 'task' => $task, 'due_date' => $dueDate], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function remind(): int
    {
        $today = now()->toImmutable()->utc()->startOfDay();
        $count = 0;
        DB::table('tasks as t')
            ->join('projects as p', 'p.id', '=', 't.project_id')
            ->join('workspaces as w', 'w.id', '=', 'p.workspace_id')
            ->join('users as u', 'u.id', '=', 't.assigned_to')
            ->join('workspace_members as wm', fn ($j) => $j->on('wm.workspace_id', '=', 'w.id')->on('wm.user_id', '=', 'u.id'))
            ->join('project_members as pm', fn ($j) => $j->on('pm.project_id', '=', 'p.id')->on('pm.user_id', '=', 'u.id'))
            ->whereNotNull('u.email_verified_at')
            ->whereNull('t.archived_at')->whereNull('p.archived_at')->whereNull('w.archived_at')
            ->where('t.status', '<>', 'DONE')
            ->whereBetween('t.due_date', [$today->toDateString(), $today->addDay()->toDateString()])
            ->select(['t.id', 't.due_date', 't.assigned_to', 't.project_id', 'w.id as workspace_id'])
            ->chunkById(250, function ($tasks) use (&$count): void {
                $rows = $tasks->map(fn ($task) => $this->row(
                    self::DEADLINE, "$task->id:$task->due_date", (int) $task->assigned_to,
                    (int) $task->workspace_id, (int) $task->project_id, (int) $task->id, $task->due_date
                ));
                $count += DB::table('notifications')->insertOrIgnore($rows->all());
            }, 't.id', 'id');

        return $count;
    }
}
