<?php

use App\Actions\TaskFlow\Invitations;
use App\Actions\TaskFlow\Memberships;
use App\Actions\TaskFlow\PendingInvitation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;

uses(RefreshDatabase::class);

function prepareDelivery(int $workspace, User $sender, string $email): PendingInvitation
{
    return DB::transaction(fn () => app(Invitations::class)->prepare(
        Workspace::query()->lockForUpdate()->findOrFail($workspace), $sender, $email, 'member'
    ));
}

it('keeps an active invitation redeemable when sending its replacement fails', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $w = createSpace($this, $owner, 'Delivery retry');
    $old = prepareDelivery($w, $owner, $invitee->email);
    expect(app(Invitations::class)->activate($w, $old->id))->toBeTrue();

    Mail::shouldReceive('raw')->once()->andThrow(new TransportException('Test transport outage'));
    $this->post("/w/$w/invitations", ['email' => $invitee->email, 'role' => 'member'])
        ->assertSessionHasErrors(['email' => 'The email could not be sent. Any previous active link still works. Try sending again.']);
    $this->get("/w/$w/members")->assertInertia(fn (Assert $page) => $page->has('invites.data', 1)->where('invites.data.0.id', $old->id));
    $this->assertDatabaseHas('workspace_invitations', ['id' => $old->id, 'delivery_pending' => false, 'revoked_at' => null]);
    expect(DB::table('workspace_invitations')->where('delivery_pending', true)->whereNotNull('revoked_at')->count())->toBe(1);

    $this->actingAs($invitee)->get('/invite/'.$old->secret)->assertRedirect('/invite');
    $this->post('/invite/accept')->assertRedirect("/w/$w");
});

it('keeps a staged link inactive and does not let a slower send replace a newer activated invitation', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $w = createSpace($this, $owner, 'Out-of-order delivery');
    $invites = app(Invitations::class);
    $previous = prepareDelivery($w, $owner, $invitee->email);
    expect($invites->activate($w, $previous->id))->toBeTrue();
    $slow = prepareDelivery($w, $owner, $invitee->email);
    $new = prepareDelivery($w, $owner, $invitee->email);

    $this->actingAs($invitee)->get('/invite/'.$new->secret)->assertRedirect('/invite');
    $this->postJson('/invite/accept')->assertForbidden();
    expect($invites->activate($w, $new->id))->toBeTrue()
        ->and($invites->activate($w, $slow->id))->toBeFalse();
    $this->assertDatabaseHas('workspace_invitations', ['id' => $new->id, 'delivery_pending' => false, 'revoked_at' => null]);
    expect(DB::table('workspace_invitations')->whereIn('id', [$previous->id, $slow->id])->whereNotNull('revoked_at')->count())->toBe(2);

    $this->get('/invite/'.$previous->secret)->assertRedirect('/invite');
    $this->postJson('/invite/accept')->assertForbidden();
    $this->get('/invite/'.$new->secret)->assertRedirect('/invite');
    $this->post('/invite/accept')->assertRedirect("/w/$w");
});

it('does not activate mail in flight after the existing invitation is explicitly revoked', function (): void {
    $owner = User::factory()->create();
    $invitee = User::factory()->create();
    $w = createSpace($this, $owner, 'Revocation in flight');
    $invites = app(Invitations::class);
    $existing = prepareDelivery($w, $owner, $invitee->email);
    expect($invites->activate($w, $existing->id))->toBeTrue();
    $pending = prepareDelivery($w, $owner, $invitee->email);
    $this->post("/w/$w/invitations/{$existing->id}/revoke")->assertRedirect();
    expect($invites->activate($w, $pending->id))->toBeFalse();
    expect(DB::table('workspace_invitations')->whereNull('revoked_at')->count())->toBe(0);
});

it('applies workspace and project archive changes once even after retries', function (): void {
    $owner = User::factory()->create();
    $w = createSpace($this, $owner, 'Archive retries');
    $p = createProject($this, $w, 'Archive project');
    foreach (["/w/$w/projects/$p" => ['projects', $p, 'Project'], "/w/$w" => ['workspaces', $w, 'Workspace']] as $base => [$table, $id, $label]) {
        $this->post($base.'/archive')->assertRedirect();
        $first = DB::table($table)->where('id', $id)->value('archived_at');
        expect($first)->not->toBeNull();
        $this->travel(1)->minutes();
        $this->post($base.'/archive')->assertRedirect();
        expect(DB::table($table)->where('id', $id)->value('archived_at'))->toBe($first);
        $this->post($base.'/restore')->assertRedirect();
        $this->post($base.'/restore')->assertRedirect();
        expect(DB::table($table)->where('id', $id)->value('archived_at'))->toBeNull();
        expect(DB::table('activity_logs')->where('workspace_id', $w)->where('action', $label.' archived')->count())->toBe(1);
        expect(DB::table('activity_logs')->where('workspace_id', $w)->where('action', $label.' restored')->count())->toBe(1);
    }
});

it('shows account deletion eligibility and refuses to discard retained workspace records', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $unlinked = User::factory()->create();
    $w = createSpace($this, $owner, 'Retained membership');
    app(Memberships::class)->setWorkspace(Workspace::findOrFail($w), $member->id, 'member');

    $this->actingAs($member)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('deletionBlocked', true));
    $this->deleteJson('/settings/profile', ['password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($member);
    $this->assertDatabaseHas('workspace_members', ['workspace_id' => $w, 'user_id' => $member->id]);
    $this->actingAs($unlinked)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('deletionBlocked', false));
});
