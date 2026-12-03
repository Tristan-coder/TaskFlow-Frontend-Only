<?php

namespace App\Http\Controllers;

use App\Actions\TaskFlow\TaskAlerts;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    private function visible(User $user): Builder
    {
        return DB::table('notifications as n')
            ->join('tasks as t', fn ($j) => $j->whereRaw("t.id = (n.data::jsonb->>'task')::bigint"))
            ->join('projects as p', 'p.id', '=', 't.project_id')
            ->join('workspaces as w', 'w.id', '=', 'p.workspace_id')
            ->join('workspace_members as wm', fn ($j) => $j->on('wm.workspace_id', '=', 'w.id')->where('wm.user_id', '=', $user->id))
            ->leftJoin('project_members as pm', fn ($j) => $j->on('pm.project_id', '=', 'p.id')->where('pm.user_id', '=', $user->id))
            ->where('n.notifiable_type', User::class)->where('n.notifiable_id', $user->id)
            ->whereIn('n.type', array_keys(TaskAlerts::LABELS))->where('t.assigned_to', $user->id)
            ->where(fn ($q) => $q->where('n.type', '<>', TaskAlerts::DEADLINE)->orWhere(fn ($q) => $q
                ->where('t.status', '<>', 'DONE')->whereRaw("t.due_date::text = n.data::jsonb->>'due_date'")))
            ->whereNull('t.archived_at')->whereNull('p.archived_at')->whereNull('w.archived_at')
            ->where(fn ($q) => $q->where('wm.role', 'admin')->orWhere('w.owner_id', $user->id)->orWhereNotNull('pm.id'));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $items = $this->visible($user)->latest('n.created_at')->orderBy('n.id')
            ->paginate(20, ['n.id', 'n.type', 'n.created_at', 'n.read_at', 't.title', 't.id as task', 'p.id as project', 'w.id as workspace']);
        $items->through(fn ($row) => [
            'id' => $row->id, 'kind' => TaskAlerts::LABELS[$row->type], 'title' => $row->title, 'created_at' => $row->created_at, 'read_at' => $row->read_at,
            'href' => route('task.show', [$row->workspace, $row->project, $row->task], false),
        ]);

        return Inertia::render('notifications/index', ['items' => $items]);
    }

    public function read(Request $request, ?string $notification = null): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if ($notification !== null) {
            abort_unless($this->visible($user)->where('n.id', $notification)->exists(), 404);
            $user->notifications()->findOrFail($notification)->markAsRead();
        } else {
            $visibleUnread = $this->visible($user)->whereNull('n.read_at')->select('n.id');
            $user->unreadNotifications()->whereIn('id', $visibleUnread)->update(['read_at' => now(), 'updated_at' => now()]);
        }

        return back();
    }
}
