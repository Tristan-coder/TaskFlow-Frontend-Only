<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use App\Queries\ProjectTaskMetrics;
use App\Queries\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function show(Request $request, int $workspace, Tenant $tenant, ProjectTaskMetrics $counts): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $w = $tenant->workspace($actor, $workspace);
        $state = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:active,archived'], 'task_state' => ['nullable', 'in:active,completed']]);
        $search = $state['search'] ?? '';
        $archived = ($state['state'] ?? 'active') === 'archived';
        $taskState = $state['task_state'] ?? 'active';
        $visible = $tenant->projects($actor, $w);
        $activeIds = (clone $visible)->whereNull('archived_at')->select('id');
        $tasks = Task::query()->whereIn('project_id', (clone $activeIds)->toBase())->whereNull('archived_at');
        $onMyTasks = $request->routeIs('workspace.my');
        $projects = $onMyTasks ? null : (clone $visible)->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when($search !== '', fn ($q) => $q->where('name', 'ilike', '%'.$search.'%'))
            ->latest('id')->paginate(12)->withQueryString();
        if ($projects !== null) {
            $projectIds = $projects->getCollection()->map(fn ($project) => (int) $project->getKey())->values()->all();
            $projectTotals = $counts->listing(array_values($projectIds));
            $projects->through(fn ($p) => $p->only(['id', 'name', 'description', 'archived_at'])
                + ($projectTotals[$p->id] ?? ['total' => 0, 'done' => 0]));
        }
        $metrics = $onMyTasks ? null : $counts->dashboard($activeIds, $tasks, $actor->id);
        $feed = DB::table('activity_logs as a')->join('users as u', 'u.id', '=', 'a.actor_id')->where('a.workspace_id', $w->id)
            ->where(fn ($q) => $q->whereIn('a.project_id', (clone $visible)->select('id')->toBase())
                ->when(Gate::allows('manage', $w) || Gate::allows('own', $w), fn ($q) => $q->orWhereNull('a.project_id')))
            ->latest('a.id')->limit(10)->get(['a.id', 'a.action', 'a.created_at', 'u.name']);

        return Inertia::render('workspaces/show', [
            'workspace' => $w->only(['id', 'name', 'description', 'archived_at']), 'projects' => $projects,
            'search' => $search, 'state' => $archived ? 'archived' : 'active',
            'taskState' => $taskState,
            'mine' => ! $onMyTasks ? null : (clone $tasks)->where('assigned_to', $actor->id)
                ->where('status', $taskState === 'completed' ? '=' : '<>', 'DONE')
                ->orderByRaw('due_date NULLS LAST')->orderBy('id')
                ->paginate(15, ['id', 'project_id', 'title', 'status', 'priority', 'due_date'], 'my_page')->withQueryString(),
            'metrics' => $metrics,
            'canManage' => Gate::allows('manage', $w), 'isOwner' => Gate::allows('own', $w), 'activity' => $feed,
            'view' => $onMyTasks ? 'mine' : 'overview',
        ]);
    }
}
