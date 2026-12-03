<?php

namespace App\Http\Controllers;

use App\Actions\TaskFlow\Audit;
use App\Actions\TaskFlow\Memberships;
use App\Actions\TaskFlow\RecordRevision;
use App\Http\Requests\NamedRecord;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\MemberOptions;
use App\Queries\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function __construct(private Tenant $tenant, private Memberships $members, private Audit $audit, private RecordRevision $revisions) {}

    public function index(Request $request): Response
    {
        return Inertia::render('workspaces/index', ['workspaces' => $this->tenant->workspaces($this->user($request))
            ->latest('id')->paginate(20, ['id', 'name', 'description', 'archived_at'])]);
    }

    public function store(NamedRecord $request): RedirectResponse
    {
        $user = $this->user($request);
        $workspace = DB::transaction(function () use ($request, $user): Workspace {
            $suffix = Str::lower(Str::random(12));
            $slug = rtrim(substr(Str::slug((string) $request->validated('name')), 0, 255 - strlen($suffix) - 1), '-');
            $workspace = Workspace::query()->create($request->safe()->only(['name', 'description']) + [
                'owner_id' => $user->id, 'slug' => ($slug ?: 'workspace').'-'.$suffix,
            ]);
            $this->members->setWorkspace($workspace, $user->id, 'admin');
            $this->audit->record($workspace->id, $user->id, 'Workspace created', 'workspace', $workspace->id);

            return $workspace;
        });

        return to_route('workspace.show', $workspace);
    }

    public function settings(Request $request, int $workspace, MemberOptions $options): Response
    {
        $user = $this->user($request);
        $w = $this->tenant->workspace($user, $workspace);
        Gate::authorize('own', $w);

        return Inertia::render('workspaces/settings', ['workspace' => $w->only(['id', 'name', 'description', 'archived_at', 'version']),
            'eligible' => $w->archived_at === null ? $options->search($user, $w) : null]);
    }

    public function update(NamedRecord $request, int $workspace): RedirectResponse
    {
        DB::transaction(function () use ($request, $workspace): void {
            $w = $this->tenant->workspace($this->user($request), $workspace, true);
            Gate::authorize('own', $w);
            abort_if($w->archived_at !== null, 403);
            if (! $this->revisions->save($w, (int) $request->validated('version'), $request->safe()->only(['name', 'description']))) {
                return;
            }
            $this->audit->record($w->id, $this->user($request)->id, 'Workspace updated', 'workspace', $w->id);
        });

        return back();
    }

    public function archive(Request $request, int $workspace): RedirectResponse
    {
        DB::transaction(function () use ($request, $workspace): void {
            $w = $this->tenant->workspace($this->user($request), $workspace, true);
            Gate::authorize('own', $w);
            $restoring = $request->routeIs('workspace.restore');
            if ($restoring === ($w->archived_at === null)) {
                return;
            }
            $w->update(['archived_at' => $restoring ? null : now()]);
            $this->audit->record($w->id, $this->user($request)->id, $restoring ? 'Workspace restored' : 'Workspace archived', 'workspace', $w->id);
        });

        return back();
    }

    public function transfer(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'password' => ['required', 'current_password']]);
        DB::transaction(function () use ($request, $workspace, $data): void {
            $user = $this->user($request);
            $w = $this->tenant->workspace($user, $workspace, true);
            Gate::authorize('own', $w);
            abort_if($w->archived_at !== null, 403);
            $to = (int) $data['user_id'];
            abort_unless($to !== $user->id && $w->roleFor($to) && User::query()->whereKey($to)->whereNotNull('email_verified_at')->exists(), 422, 'Select a verified workspace member.');
            $this->members->setWorkspace($w, $to, 'admin');
            $w->update(['owner_id' => $to]);
            $this->audit->record($w->id, $user->id, 'Ownership transferred', 'workspace', $w->id);
        });

        return to_route('workspace.show', $workspace);
    }

    public function memberIndex(Request $request, int $workspace): Response
    {
        $user = $this->user($request);
        $w = $this->tenant->workspace($user, $workspace);
        $canManage = Gate::allows('manage', $w);

        return Inertia::render('workspaces/members', [
            'workspace' => $w->only(['id', 'name', 'owner_id', 'archived_at']), 'role' => $w->roleFor($user->id), 'canManage' => $canManage,
            'members' => DB::table('workspace_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.workspace_id', $w->id)->orderBy('u.id')->paginate(25, ['u.id', 'u.name', 'm.role'])->withQueryString(),
            'invites' => $canManage ? DB::table('workspace_invitations')->where('workspace_id', $w->id)->where('delivery_pending', false)->whereNull('accepted_at')->whereNull('revoked_at')
                ->where('expires_at', '>', now())->when($w->roleFor($user->id) !== 'owner', fn ($query) => $query->where('role', 'member'))->latest('id')->paginate(25, ['id', 'email', 'role', 'expires_at'], 'invites_page')->withQueryString() : null,
        ]);
    }

    public function memberChange(Request $request, int $workspace, int $member): RedirectResponse
    {
        $remove = $request->isMethod('DELETE');
        $role = $remove ? null : (string) $request->validate(['role' => ['required', 'in:admin,member']])['role'];
        DB::transaction(function () use ($request, $workspace, $member, $remove, $role): void {
            $user = $this->user($request);
            $w = $this->tenant->workspace($user, $workspace, true);
            Gate::authorize('manage', $w);
            $old = $w->roleFor($member);
            abort_if($old === null, 404);
            abort_if($old === 'owner' || ((! $remove || $old === 'admin') && Gate::denies('own', $w)), 403);
            if ($remove) {
                DB::table('workspace_invitations')->where('workspace_id', $w->id)
                    ->where('invited_by', $member)->whereNull('accepted_at')->whereNull('revoked_at')
                    ->update(['revoked_at' => now(), 'updated_at' => now()]);
                $this->members->removeWorkspace($w, $member);
            } else {
                $this->members->setWorkspace($w, $member, (string) $role);
            }
            $this->audit->record($w->id, $user->id, $remove ? 'Workspace member removed' : 'Workspace role changed', 'member', $member);
        });

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
