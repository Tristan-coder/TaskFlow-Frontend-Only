<?php

namespace App\Http\Controllers;

use App\Actions\TaskFlow\Audit;
use App\Actions\TaskFlow\Memberships;
use App\Actions\TaskFlow\RecordRevision;
use App\Http\Requests\NamedRecord;
use App\Models\Task;
use App\Models\User;
use App\Queries\MemberOptions;
use App\Queries\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(private Tenant $tenant, private Audit $audit, private Memberships $members, private RecordRevision $revisions) {}

    public function store(NamedRecord $request, int $workspace): RedirectResponse
    {
        $user = $this->user($request);
        $id = DB::transaction(function () use ($request, $user, $workspace): int {
            $w = $this->tenant->workspace($user, $workspace, true);
            Gate::authorize('manage', $w);
            $p = $w->projects()->create($request->safe()->only(['name', 'description']) + ['created_by' => $user->id]);
            $this->members->setProject($p, $user->id, 'manager');
            $this->audit->record($w->id, $user->id, 'Project created', 'project', $p->id, $p->id);

            return (int) $p->id;
        });

        return to_route('project.show', [$workspace, $id]);
    }

    public function show(Request $request, int $workspace, int $project, MemberOptions $options): Response
    {
        $user = $this->user($request);
        $w = $this->tenant->workspace($user, $workspace);
        $p = $this->tenant->project($user, $w, $project);
        $canManage = Gate::allows('manage', [$p, $w]);
        $filter = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'priority' => ['nullable', 'in:LOW,MEDIUM,HIGH,URGENT']]);
        $search = $filter['search'] ?? '';
        $priority = $filter['priority'] ?? '';
        $base = $p->tasks()->whereNull('archived_at')
            ->when($search !== '', fn ($query) => $query->where('title', 'ilike', '%'.$search.'%'))
            ->when($priority !== '', fn ($query) => $query->where('priority', $priority));
        // One aggregate for all filtered columns; paginate without four extra count queries.
        $sizes = (clone $base)->selectRaw('status, count(*) AS tally')->groupBy('status')->pluck('tally', 'status');
        $columns = [];
        foreach (Task::STATUSES as $status) {
            $columns[$status] = (clone $base)->where('status', $status)->orderBy('position')->paginate(40,
                ['id', 'title', 'status', 'priority', 'due_date', 'version', 'assigned_to'],
                strtolower($status).'_page', total: (int) $sizes->get($status, 0))->withQueryString();
        }

        $assigneeIds = collect($columns)->flatMap(fn ($column) => $column->getCollection()->pluck('assigned_to'))
            ->filter()->unique()->values();
        $roster = DB::table('project_members as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')->where('m.project_id', $p->id);

        return Inertia::render('projects/show', [
            'workspace' => $w->only(['id', 'name']), 'project' => $p->only(['id', 'name', 'description', 'archived_at', 'board_version', 'version']),
            'columns' => $columns, 'filters' => ['search' => $search, 'priority' => $priority], 'canWrite' => Gate::allows('write', [$p, $w]),
            'canManage' => $canManage, 'canArchive' => Gate::allows('manage', $w),
            'archivedTasks' => $p->tasks()->whereNotNull('archived_at')->orderByDesc('id')->paginate(15, ['id', 'title'], 'archive_page')->withQueryString(),
            'boardMembers' => $assigneeIds->isEmpty() ? [] : (clone $roster)->whereIn('m.user_id', $assigneeIds)->get(['u.id', 'u.name']),
            'members' => $roster->orderBy('u.name')->orderBy('u.id')
                ->simplePaginate(30, ['u.id', 'u.name', 'm.role'], 'project_member_page')->withQueryString(),
            'eligible' => $canManage ? $options->search($user, $w, $p) : null,
            'activity' => DB::table('activity_logs as a')->join('users as u', 'u.id', '=', 'a.actor_id')->where('a.project_id', $p->id)
                ->latest('a.id')->limit(10)->get(['a.id', 'a.action', 'a.created_at', 'u.name']),
        ]);
    }

    public function update(NamedRecord $request, int $workspace, int $project): RedirectResponse
    {
        $this->mutate($request, $workspace, $project, function ($p, $w, $user) use ($request): void {
            Gate::authorize('manage', [$p, $w]);
            if (! $this->revisions->save($p, (int) $request->validated('version'), $request->safe()->only(['name', 'description']))) {
                return;
            }
            $this->audit->record($w->id, $user->id, 'Project updated', 'project', $p->id, $p->id);
        });

        return back();
    }

    public function archive(Request $request, int $workspace, int $project): RedirectResponse
    {
        $this->mutate($request, $workspace, $project, function ($p, $w, $user) use ($request): void {
            Gate::authorize('manage', $w);
            $restore = $request->routeIs('project.restore');
            if ($restore === ($p->archived_at === null)) {
                return;
            }
            $p->update(['archived_at' => $restore ? null : now()]);
            $this->audit->record($w->id, $user->id, $restore ? 'Project restored' : 'Project archived', 'project', $p->id, $p->id);
        });

        return back();
    }

    public function member(Request $request, int $workspace, int $project): RedirectResponse
    {
        $remove = $request->isMethod('DELETE');
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'role' => [$remove ? 'prohibited' : 'required', 'in:manager,member']]);
        $this->mutate($request, $workspace, $project, function ($p, $w, $user) use ($data, $remove): void {
            Gate::authorize('manage', [$p, $w]);
            $id = (int) $data['user_id'];
            abort_if($w->roleFor($id) === null, 422, 'Select a workspace member.');
            $old = DB::table('project_members')->where('project_id', $p->id)->where('user_id', $id)->value('role');
            abort_if(($old === 'manager' || ($data['role'] ?? null) === 'manager') && Gate::denies('manage', $w), 403);
            if ($remove) {
                $this->members->removeProject($p, $id);
            } else {
                $this->members->setProject($p, $id, $data['role']);
            }
            $this->audit->record($w->id, $user->id, $remove ? 'Project member removed' : 'Project membership set', 'member', $id, $p->id);
        });

        return back();
    }

    private function mutate(Request $request, int $workspace, int $project, callable $callback): void
    {
        DB::transaction(function () use ($request, $workspace, $project, $callback): void {
            $user = $this->user($request);
            $w = $this->tenant->workspaceForProjectWrite($user, $workspace);
            $p = $this->tenant->project($user, $w, $project, true);
            $callback($p, $w, $user);
        });
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
