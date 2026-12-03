<?php

namespace App\Queries;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ProjectTaskMetrics
{
    /**
     * Only use the authorized, active project query. Counts do not grant access.
     *
     * @param  Builder<Project>  $active
     * @param  Builder<Task>  $liveTasks
     * @return array{projects: int, tasks: int, done: int, overdue: int, assigned: int, statuses: array<string, int>}
     */
    public function dashboard(Builder $active, Builder $liveTasks, int $actor): array
    {
        $counts = DB::table('project_task_buckets')->whereIn('project_id', (clone $active)->toBase())
            ->selectRaw("status, sum(task_count) AS tally,
                sum(task_count) FILTER (WHERE status <> 'DONE' AND due_day > '-infinity'::date AND due_day < ?) AS overdue",
                [now('UTC')->toDateString()])
            ->groupBy('status')->get()->keyBy('status');

        return [
            'projects' => (clone $active)->count(),
            'tasks' => (int) $counts->sum('tally'),
            'done' => (int) ($counts->get('DONE')->tally ?? 0),
            'overdue' => (int) $counts->sum('overdue'),
            'assigned' => (clone $liveTasks)->where('assigned_to', $actor)->count(),
            'statuses' => collect(Task::STATUSES)->mapWithKeys(fn ($status) => [$status => (int) ($counts->get($status)->tally ?? 0)])->all(),
        ];
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<int, array{total: int, done: int}>
     */
    public function listing(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        return DB::table('project_task_buckets')->whereIn('project_id', $projectIds)
            ->selectRaw("project_id, sum(task_count) AS total, sum(task_count) FILTER (WHERE status = 'DONE') AS done")
            ->groupBy('project_id')->get()->mapWithKeys(fn ($row) => [
                (int) $row->project_id => ['total' => (int) $row->total, 'done' => (int) $row->done],
            ])->all();
    }
}
