<?php

namespace App\Actions\TaskFlow;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Invitations
{
    public function __construct(private Memberships $members, private Audit $audit) {}

    public function prepare(Workspace $workspace, User $actor, string $email, string $role): PendingInvitation
    {
        Gate::forUser($actor)->authorize('manage', $workspace);
        abort_if($role === 'admin' && Gate::forUser($actor)->denies('own', $workspace), 403);
        $email = Str::lower(trim($email));
        $target = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($target && $workspace->roleFor($target->id) !== null) {
            throw ValidationException::withMessages(['email' => 'This teammate already belongs to the workspace.']);
        }
        $secret = bin2hex(random_bytes(32));
        $id = DB::table('workspace_invitations')->insertGetId([
            'workspace_id' => $workspace->id, 'email' => $email, 'role' => $role,
            'token_hash' => hash('sha256', $secret), 'invited_by' => $actor->id, 'delivery_pending' => true,
            'expires_at' => now()->addDays(3), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return new PendingInvitation((int) $id, $email, $secret);
    }

    public function cancelPending(int $id): void
    {
        DB::table('workspace_invitations')->where('id', $id)->where('delivery_pending', true)
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    public function activate(int $workspaceId, int $id): bool
    {
        return DB::transaction(function () use ($workspaceId, $id): bool {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspaceId);
            $pending = DB::table('workspace_invitations')->where('workspace_id', $workspaceId)
                ->where('id', $id)->where('delivery_pending', true)->whereNull('revoked_at')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $pending) {
                return false;
            }

            $issuerRole = $workspace->roleFor((int) $pending->invited_by);
            $recipient = User::query()->whereRaw('lower(email) = ?', [$pending->email])->first();
            $delivered = DB::table('workspace_invitations')->where('workspace_id', $workspaceId)
                ->where('email', $pending->email)->where('delivery_pending', false);

            if ($workspace->archived_at !== null
                || ($issuerRole !== 'owner' && ! ($issuerRole === 'admin' && $pending->role === 'member'))
                || ($recipient && $workspace->roleFor($recipient->id) !== null)
                || (clone $delivered)->where('id', '>', $id)->exists()) {
                $this->cancelPending($id);

                return false;
            }

            $delivered->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            DB::table('workspace_invitations')->where('id', $id)
                ->update(['delivery_pending' => false, 'updated_at' => now()]);
            $this->audit->record($workspaceId, (int) $pending->invited_by, 'Member invited', 'invitation', $id);

            return true;
        });
    }

    public function accept(string $hash, User $user): int
    {
        return DB::transaction(function () use ($hash, $user): int {
            $initial = DB::table('workspace_invitations')->where('token_hash', $hash)->first(['workspace_id']);
            abort_if(! $initial, 404, 'Invitation unavailable.');
            $workspace = Workspace::query()->whereKey($initial->workspace_id)->lockForUpdate()->firstOrFail();
            $invitation = DB::table('workspace_invitations')->where('token_hash', $hash)->whereNull('accepted_at')->whereNull('revoked_at')
                ->where('delivery_pending', false)->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($invitation && $workspace->archived_at === null && $user->hasVerifiedEmail() && Str::lower($user->email) === $invitation->email, 403, 'Invitation unavailable for this account.');
            $issuerRole = $workspace->roleFor((int) $invitation->invited_by);
            abort_unless($issuerRole === 'owner' || ($issuerRole === 'admin' && $invitation->role === 'member'), 403, 'Invitation unavailable.');
            if ($workspace->roleFor($user->id) === null) {
                $this->members->setWorkspace($workspace, $user->id, $invitation->role);
            }
            DB::table('workspace_invitations')->where('id', $invitation->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $this->audit->record($workspace->id, $user->id, 'Invitation accepted', 'member', $user->id);

            return (int) $workspace->id;
        });
    }
}
