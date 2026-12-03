<?php

use App\Actions\TaskFlow\Invitations;
use App\Actions\TaskFlow\Memberships;
use App\Jobs\DeliverAssignment;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createSpace($client, User $user, string $name): int
{
    $client->actingAs($user)->post('/workspaces', ['name' => $name])->assertRedirect();

    return (int) DB::table('workspaces')->where('name', $name)->value('id');
}

function createProject($client, int $workspace, string $name): int
{
    $client->post("/w/$workspace/projects", ['name' => $name])->assertRedirect();

    return (int) DB::table('projects')->where('name', $name)->value('id');
}

it('keeps private resources hidden and protects the single owner', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $w = createSpace($this, $owner, 'Harbor Studio');
    $p = createProject($this, $w, 'Private Atlas');
    $this->post("/w/$w/projects/$p/tasks", ['title' => 'Classified draft', 'priority' => 'HIGH'])->assertRedirect();
    $task = DB::table('tasks')->value('id');
    $this->assertDatabaseHas('workspace_members', ['workspace_id' => $w, 'user_id' => $owner->id]);
    $this->delete("/w/$w/members/".$owner->id)->assertForbidden();
    app(Memberships::class)->setWorkspace(Workspace::findOrFail($w), $member->id, 'member');
    $this->actingAs($member)->get("/w/$w")->assertInertia(fn (Assert $page) => $page->where('metrics.projects', 0)->where('metrics.tasks', 0));
    $this->get("/w/$w/projects/$p/tasks/$task")->assertNotFound();
    $this->patch("/w/$w/members/".$member->id, ['role' => 'admin'])->assertForbidden();
    $this->actingAs($outsider)->get("/w/$w")->assertNotFound();
    $this->patchJson("/w/$w/projects/$p/tasks/$task/move", ['version' => 1, 'board_version' => 2, 'status' => 'DONE'])->assertNotFound();
});

it('accepts one verified invite then assigns, moves, comments and revokes access', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $intruder = User::factory()->create();
    $w = createSpace($this, $owner, 'Orbit Studio');
    $p = createProject($this, $w, 'Orbit Site');
    $base = "/w/$w/projects/$p";
    $this->post($base.'/tasks', ['title' => 'Design review', 'priority' => 'HIGH'])->assertRedirect();
    $id = (int) DB::table('tasks')->value('id');
    $path = $base.'/tasks/'.$id;
    $this->patch($path.'/assignee', ['user_id' => $member->id, 'version' => 1])->assertSessionHasErrors('user_id');

    $pending = DB::transaction(fn () => app(Invitations::class)->prepare(
        Workspace::findOrFail($w), $owner, $member->email, 'member'
    ));
    expect(app(Invitations::class)->activate($w, $pending->id))->toBeTrue();
    $secret = $pending->secret;
    $this->actingAs($intruder)->get('/invite/'.$secret)->assertRedirect('/invite');
    $this->post('/invite/accept')->assertForbidden();
    $this->actingAs($member)->get('/invite/'.$secret)->assertRedirect('/invite');
    $this->post('/invite/accept')->assertRedirect("/w/$w");
    $this->get('/invite/'.$secret);
    $this->post('/invite/accept')->assertForbidden();

    $this->actingAs($owner)->post($base.'/members', ['user_id' => $member->id, 'role' => 'member'])->assertRedirect();
    $this->patch($path.'/assignee', ['user_id' => $member->id, 'version' => 1])->assertRedirect();
    $event = (int) DB::table('activity_logs')->where('action', 'Task assigned')->value('id');
    $this->assertDatabaseCount('jobs', 1);
    $job = new DeliverAssignment($event, $member->id, $w, $p, $id);
    $job->handle();
    $job->handle();
    $this->assertDatabaseCount('notifications', 1);

    $this->actingAs($member)->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('items.data.0.title', 'Design review'));
    $this->patchJson($path.'/move', ['version' => 2, 'board_version' => 2, 'status' => 'DONE'])->assertOk();
    $this->patchJson($path.'/move', ['version' => 2, 'board_version' => 2, 'status' => 'TODO'])->assertStatus(409);
    $this->assertDatabaseHas('tasks', ['id' => $id, 'status' => 'DONE', 'version' => 3]);
    $this->get("/w/$w")->assertInertia(fn (Assert $page) => $page->where('metrics.done', 1)->where('metrics.assigned', 1));
    $this->post($path.'/comments', ['body' => 'Looks good <script>plain</script>.'])->assertRedirect();
    $comment = (int) DB::table('task_comments')->value('id');
    $this->actingAs($owner)->patch($path.'/comments/'.$comment, ['body' => 'Attempted override', 'version' => 1])->assertForbidden();
    $this->delete("/w/$w/members/".$member->id)->assertRedirect();
    $this->actingAs($member)->get($path)->assertNotFound();
    $this->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('items.total', 0));
    $this->assertDatabaseHas('tasks', ['id' => $id, 'assigned_to' => null]);
});

it('archives projects read only and keeps task order unique after a rebalance', function (): void {
    $user = User::factory()->create();
    $w = createSpace($this, $user, 'Demo Lab');
    $p = createProject($this, $w, 'Release');
    $base = "/w/$w/projects/$p";
    foreach (['One', 'Two', 'Three'] as $title) {
        $this->post($base.'/tasks', ['title' => $title, 'priority' => 'MEDIUM'])->assertRedirect();
    }
    $ids = DB::table('tasks')->orderBy('id')->pluck('id')->all();
    DB::table('tasks')->where('id', $ids[0])->update(['position' => 1]);
    DB::table('tasks')->where('id', $ids[1])->update(['position' => 2]);
    $this->patchJson($base.'/tasks/'.$ids[2].'/move', ['version' => 1, 'board_version' => 4, 'status' => 'TODO', 'before' => $ids[1]])->assertOk();
    expect(DB::table('tasks')->orderBy('position')->pluck('id')->all())->toBe([$ids[0], $ids[2], $ids[1]]);
    $this->post($base.'/archive')->assertRedirect();
    $this->get($base)->assertOk();
    $this->post($base.'/tasks', ['title' => 'Not writable', 'priority' => 'LOW'])->assertForbidden();
    $this->post($base.'/restore')->assertRedirect();
    $this->post($base.'/tasks', ['title' => 'Now writable', 'priority' => 'LOW'])->assertRedirect();
});
