<?php

namespace App\Http\Controllers;

use App\Actions\TaskFlow\Audit;
use App\Actions\TaskFlow\Board;
use App\Actions\TaskFlow\RecordRevision;
use App\Actions\TaskFlow\TaskAlerts;
use App\Http\Requests\MoveData;
use App\Http\Requests\TaskAssignmentData;
use App\Http\Requests\TaskCommentData;
use App\Http\Requests\TaskData;
use App\Jobs\DeliverAssignment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\MemberOptions;
use App\Queries\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function __construct(private Tenant $tenant, private Board $board, private Audit $audit, private TaskAlerts $alerts, private RecordRevision $revisions) {}

    public function store(TaskData $request, int $workspace, int $project): RedirectResponse
    {
        $this->writeProject($request, $workspace, $project, function (Workspace $w, Project $p, User $actor) use ($request): void {
            Gate::authorize('write', [$p, $w]);
            $task = $p->tasks()->create($request->safe()->only(['title', 'description', 'priority', 'due_date']) + [
                'status' => 'TODO', 'position' => $this->board->end($p, 'TODO'), 'created_by' => $actor->id,
            ]);
            $p->increment('board_version');
            $this->audit->record($w->id, $actor->id, 'Task created', 'task', $task->id, $p->id);
        });

        return back();
    }

    public function show(Request $request, int $workspace, int $project, int $task, MemberOptions $options): Response
    {
        $actor = $this->user($request);
        $w = $this->tenant->workspace($actor, $workspace);
        $p = $this->tenant->project($actor, $w, $project);
        $t = $p->tasks()->findOrFail($task);
        $canManage = Gate::allows('manage', [$p, $w]);
        $canWrite = Gate::allows('write', [$t, $p, $w]);

        return Inertia::render('tasks/show', [
            'workspace' => $w->only(['id', 'name']), 'project' => $p->only(['id', 'name']),
            'task' => $t->only(['id', 'title', 'description', 'status', 'priority', 'due_date', 'assigned_to', 'archived_at', 'version']),
            'canWrite' => $canWrite, 'canManage' => $canManage, 'actor' => $actor->id,
            'assignee' => $options->assignee($p, $t->assigned_to === null ? null : (int) $t->assigned_to),
            'assignmentOptions' => $canManage && $canWrite ? $options->projectMembers($p) : null,
            'comments' => DB::table('task_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('c.task_id', $t->id)->latest('c.id')
                ->paginate(15, ['c.id', 'c.user_id', 'c.body', 'c.updated_at', 'c.version', 'u.name']),
            'activity' => DB::table('activity_logs as a')->join('users as u', 'u.id', '=', 'a.actor_id')->where('a.project_id', $p->id)
                ->where('a.subject_type', 'task')->where('a.subject_id', $t->id)->latest('a.id')->limit(20)->get(['a.id', 'a.action', 'a.created_at', 'u.name']),
        ]);
    }

    public function update(TaskData $request, int $workspace, int $project, int $task): RedirectResponse
    {
        $this->write($request, $workspace, $project, $task, function (Workspace $w, Project $p, User $actor, Task $t) use ($request): void {
            Gate::authorize('write', [$t, $p, $w]);
            $this->board->assertTaskVersion($t, (int) $request->validated('version'));
            $t->fill($request->safe()->only(['title', 'description', 'priority', 'due_date']));
            if (! $t->isDirty()) {
                return;
            }
            $t->version = (int) $t->version + 1;
            $t->save();
            $event = $this->audit->record($w->id, $actor->id, 'Task updated', 'task', $t->id, $p->id);
            $this->alerts->notifyAssignee(TaskAlerts::DETAILS, $actor->id, $event, $w, $p, $t);
        });

        return back();
    }

    public function move(MoveData $request, int $workspace, int $project, int $task): JsonResponse
    {
        $this->write($request, $workspace, $project, $task, function (Workspace $w, Project $p, User $actor, Task $t) use ($request): void {
            Gate::authorize('write', [$t, $p, $w]);
            $data = $request->validated();
            $changed = $data['status'] !== $t->status;
            $done = $changed && $data['status'] === 'DONE';
            $this->board->move($p, $t, $data['status'], isset($data['before']) ? (int) $data['before'] : null, (int) $data['version'], (int) $data['board_version']);
            $event = $this->audit->record($w->id, $actor->id, $done ? 'Task completed' : 'Task moved', 'task', $t->id, $p->id);
            if ($changed) {
                $this->alerts->notifyAssignee(TaskAlerts::STATUS, $actor->id, $event, $w, $p, $t);
            }
        });

        return response()->json(['ok' => true]);
    }

    public function assign(TaskAssignmentData $request, int $workspace, int $project, int $task): RedirectResponse
    {
        $data = $request->validated();
        $this->write($request, $workspace, $project, $task, function (Workspace $w, Project $p, User $actor, Task $t) use ($data): void {
            Gate::authorize('manage', [$p, $w]);
            Gate::authorize('write', [$t, $p, $w]);
            $this->board->assertTaskVersion($t, (int) $data['version']);
            $assignee = isset($data['user_id']) ? (int) $data['user_id'] : null;
            if ($assignee && ! DB::table('project_members')->where('project_id', $p->id)->where('user_id', $assignee)->exists()) {
                throw ValidationException::withMessages(['user_id' => 'Select a member of this project.']);
            }
            if ($t->assigned_to === $assignee) {
                return;
            }
            $t->update(['assigned_to' => $assignee, 'version' => (int) $t->version + 1]);
            $event = $this->audit->record($w->id, $actor->id, $assignee ? 'Task assigned' : 'Task unassigned', 'task', $t->id, $p->id);
            if ($assignee && $assignee !== $actor->id) {
                // This queue uses the same PostgreSQL transaction; the job is invisible until commit.
                DeliverAssignment::dispatch($event, $assignee, $w->id, $p->id, $t->id)->onConnection('database')->beforeCommit();
            }
        });

        return back();
    }

    public function archive(Request $request, int $workspace, int $project, int $task): RedirectResponse
    {
        $this->write($request, $workspace, $project, $task, function (Workspace $w, Project $p, User $actor, Task $t) use ($request): void {
            Gate::authorize('manage', [$p, $w]);
            $restore = $request->routeIs('task.restore');
            if ($restore === ($t->archived_at === null)) {
                return;
            }
            $t->update(['archived_at' => $restore ? null : now(), 'position' => $restore ? $this->board->end($p, $t->status) : $t->position, 'version' => (int) $t->version + 1]);
            $p->increment('board_version');
            $this->audit->record($w->id, $actor->id, $restore ? 'Task restored' : 'Task archived', 'task', $t->id, $p->id);
        });

        return to_route('project.show', [$workspace, $project]);
    }

    public function comment(TaskCommentData $request, int $workspace, int $project, int $task, ?int $comment = null): RedirectResponse
    {
        $remove = $request->isMethod('DELETE');
        $body = $remove ? '' : (string) $request->validated('body');
        $this->write($request, $workspace, $project, $task, function (Workspace $w, Project $p, User $actor, Task $t) use ($remove, $body, $comment, $request): void {
            Gate::authorize('write', [$t, $p, $w]);
            if ($comment) {
                $existing = $t->comments()->findOrFail($comment);
                Gate::authorize('change', [$existing, $t, $p, $w]);
                if ($remove) {
                    $existing->delete();
                } elseif (! $this->revisions->save($existing, (int) $request->validated('version'), ['body' => $body])) {
                    return;
                }
            } else {
                $t->comments()->create(['user_id' => $actor->id, 'body' => $body]);
            }
            $event = $this->audit->record($w->id, $actor->id, $remove ? 'Comment deleted' : ($comment ? 'Comment edited' : 'Comment added'), 'task', $t->id, $p->id);
            if (! $comment && ! $remove) {
                $this->alerts->notifyAssignee(TaskAlerts::COMMENT, $actor->id, $event, $w, $p, $t);
            }
        });

        return back();
    }

    /** @param callable(Workspace, Project, User, Task): void $operation */
    private function write(Request $request, int $workspace, int $project, int $task, callable $operation): void
    {
        $this->writeProject($request, $workspace, $project, function (Workspace $w, Project $p, User $actor) use ($task, $operation): void {
            $operation($w, $p, $actor, $p->tasks()->findOrFail($task));
        });
    }

    /** @param callable(Workspace, Project, User): void $operation */
    private function writeProject(Request $request, int $workspace, int $project, callable $operation): void
    {
        DB::transaction(function () use ($request, $workspace, $project, $operation): void {
            $actor = $this->user($request);
            $w = $this->tenant->workspaceForProjectWrite($actor, $workspace);
            $p = $this->tenant->project($actor, $w, $project, true);
            $operation($w, $p, $actor);
        });
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
