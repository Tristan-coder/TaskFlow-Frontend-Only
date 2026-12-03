<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Ramsey\Uuid\Uuid;

class DeliverAssignment implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $event, public int $recipient, public int $workspace, public int $project, public int $task) {}

    public function handle(): void
    {
        $user = User::query()->find($this->recipient);
        $workspace = Workspace::query()->find($this->workspace);
        $project = Project::query()->find($this->project);
        $task = Task::query()->where('project_id', $this->project)->whereKey($this->task)->first();

        if (! $user || ! $workspace || ! $project || ! $task || (int) $task->assigned_to !== $this->recipient
            || $task->archived_at !== null || Gate::forUser($user)->denies('view', [$project, $workspace])) {
            return;
        }
        DB::table('notifications')->insertOrIgnore([
            'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "taskflow:assignment:{$this->event}:{$this->recipient}")->toString(),
            'type' => self::class, 'notifiable_type' => User::class, 'notifiable_id' => $this->recipient,
            'data' => json_encode(['workspace' => $this->workspace, 'project' => $this->project, 'task' => $this->task], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
