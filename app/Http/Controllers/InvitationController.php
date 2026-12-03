<?php

namespace App\Http\Controllers;

use App\Actions\TaskFlow\Invitations;
use App\Models\User;
use App\Queries\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class InvitationController extends Controller
{
    public function store(Request $request, int $workspace, Tenant $tenant, Invitations $invitations): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'role' => ['required', 'in:admin,member']]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $pending = DB::transaction(fn () => $invitations->prepare($tenant->workspace($user, $workspace, true), $user, $data['email'], $data['role']));
        $url = route('invite.capture', $pending->secret);
        try {
            $sent = Mail::raw("You have a TaskFlow invitation. This link expires in 72 hours.\n\n".$url, fn ($message) => $message->to($pending->email)->subject('Your TaskFlow invitation'));
        } catch (TransportExceptionInterface) {
            $sent = null;
        }

        if ($sent === null) {
            $invitations->cancelPending($pending->id);

            return back()->withErrors(['email' => 'The email could not be sent. Any previous active link still works. Try sending again.']);
        }

        if (! $invitations->activate($workspace, $pending->id)) {
            return back()->withErrors(['email' => 'This link was not activated. Check for a newer invitation or changed workspace access.']);
        }

        return back();
    }

    public function capture(Request $request, string $token): RedirectResponse
    {
        abort_unless((bool) preg_match('/\A[a-f0-9]{64}\z/', $token), 404);
        $request->session()->put('taskflow.invite', hash('sha256', $token));

        return to_route('invite.show')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): Response
    {
        return Inertia::render('workspaces/invite', ['pending' => $request->session()->has('taskflow.invite')]);
    }

    public function accept(Request $request, Invitations $invites): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $hash = $request->session()->get('taskflow.invite');
        abort_unless(is_string($hash), 404);
        $workspace = $invites->accept($hash, $user);
        $request->session()->forget('taskflow.invite');

        return to_route('workspace.show', $workspace);
    }

    public function revoke(Request $request, int $workspace, int $invite, Tenant $tenant): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        DB::transaction(function () use ($user, $workspace, $invite, $tenant): void {
            $w = $tenant->workspace($user, $workspace, true);
            Gate::authorize('manage', $w);
            $query = DB::table('workspace_invitations')->where('workspace_id', $w->id)->whereNull('accepted_at')->whereNull('revoked_at');
            if (Gate::denies('own', $w)) {
                $query->where('role', 'member');
            }
            $active = (clone $query)->where('id', $invite)->where('delivery_pending', false)->first();
            abort_if($active === null, 404);
            $query->where('email', $active->email)->where(fn ($same) => $same->where('id', $invite)->orWhere('delivery_pending', true))
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
        });

        return back();
    }
}
