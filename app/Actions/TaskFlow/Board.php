<?php

namespace App\Actions\TaskFlow;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Board
{
    private const STEP = 1024;

    public function end(Project $project, string $status): int
    {
        return (int) $project->tasks()->whereNull('archived_at')->where('status', $status)->max('position') + self::STEP;
    }

    public function assertTaskVersion(Task $task, int $version): void
    {
        if ((int) $task->version !== $version) {
            throw ValidationException::withMessages(['version' => 'This task changed. Reload and try again.']);
        }
    }

    public function move(Project $project, Task $task, string $status, ?int $before, int $taskVersion, int $boardVersion): void
    {
        abort_unless((int) $project->board_version === $boardVersion && (int) $task->version === $taskVersion, 409, 'The board changed. Reload and try again.');
        $query = $project->tasks()->whereNull('archived_at')->where('status', $status)->whereKeyNot($task->id);
        $next = $before ? (clone $query)->find($before) : null;
        abort_if($before && ! $next, 409, 'The destination changed. Reload and try again.');

        if ($next) {
            $lower = (int) (clone $query)->where('position', '<', $next->position)->max('position');
            if ((int) $next->position - $lower < 2) {
                $this->rebalance($project, $status);
                $next->refresh();
                $lower = (int) (clone $query)->where('position', '<', $next->position)->max('position');
            }
            $position = $lower + intdiv((int) $next->position - $lower, 2);
        } else {
            $position = $this->end($project, $status);
        }

        $task->update([
            'status' => $status, 'position' => $position, 'version' => $taskVersion + 1,
            'completed_at' => $status === 'DONE' ? ($task->completed_at ?? now()) : null,
        ]);
        $project->increment('board_version');
    }

    private function rebalance(Project $project, string $status): void
    {
        $params = [$project->id, $status];
        // Existing live positions are positive. Stage the entire column in a disjoint range.
        DB::update('UPDATE tasks SET position = -position WHERE project_id = ? AND status = ? AND archived_at IS NULL', $params);
        DB::update('WITH ordering AS (
            SELECT id, row_number() OVER (ORDER BY position DESC) * 1024 AS new_position
            FROM tasks WHERE project_id = ? AND status = ? AND archived_at IS NULL
        ) UPDATE tasks SET position = ordering.new_position FROM ordering WHERE tasks.id = ordering.id', $params);
    }
}
