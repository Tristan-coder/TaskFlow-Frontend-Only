<?php

namespace App\Jobs;

use App\Actions\TaskFlow\TaskAlerts;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeliverTaskUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public string $type,
        public int $event,
        public int $recipient,
        public int $workspace,
        public int $project,
        public int $task,
    ) {}

    public function handle(TaskAlerts $alerts): void
    {
        $user = User::query()->find($this->recipient);
        $workspace = Workspace::query()->whereNull('archived_at')->find($this->workspace);
        $project = Project::query()->whereNull('archived_at')->find($this->project);
        $task = Task::query()->where('project_id', $this->project)->whereNull('archived_at')->find($this->task);

        if (! $user?->hasVerifiedEmail() || ! $workspace || ! $project || ! $task
            || (int) $task->assigned_to !== $this->recipient
            || Gate::forUser($user)->denies('view', [$project, $workspace])) {
            return;
        }

        DB::table('notifications')->insertOrIgnore($alerts->row(
            $this->type, (string) $this->event, $this->recipient, $this->workspace, $this->project, $this->task
        ));
    }
}
