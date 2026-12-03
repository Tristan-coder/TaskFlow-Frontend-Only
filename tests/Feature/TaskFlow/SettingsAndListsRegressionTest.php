<?php

use App\Actions\TaskFlow\Memberships;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('rejects stale workspace settings with no update or duplicate audit event', function (): void {
    $owner = User::factory()->create();
    $w = createSpace($this, $owner, 'Workspace revision');
    $url = "/w/$w";
    $this->get("$url/settings")->assertInertia(fn (Assert $page) => $page->where('workspace.version', 1));
    $this->patch("$url", ['version' => 1, 'name' => 'Workspace revision', 'description' => 'New description'])->assertRedirect();
    $this->patchJson("$url", ['version' => 1, 'name' => 'Old draft rename'])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->patch("$url", ['version' => 2, 'name' => 'Workspace revision', 'description' => 'New description'])->assertRedirect();
    $this->assertDatabaseHas('workspaces', ['id' => $w, 'name' => 'Workspace revision', 'description' => 'New description', 'version' => 2]);
    expect(DB::table('activity_logs')->where('workspace_id', $w)->where('action', 'Workspace updated')->count())->toBe(1);
});

it('rejects stale project settings across an owner and authorized admin', function (): void {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $w = createSpace($this, $owner, 'Concurrent editors');
    $p = createProject($this, $w, 'Project revision');
    app(Memberships::class)->setWorkspace(Workspace::findOrFail($w), $admin->id, 'admin');
    $url = "/w/$w/projects/$p";
    $this->actingAs($admin)->patch($url, ['name' => 'Project revision', 'description' => 'Admin edit', 'version' => 1])->assertRedirect();
    $this->actingAs($owner)->patchJson($url, ['name' => 'Stale rename', 'description' => null, 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->assertDatabaseHas('projects', ['id' => $p, 'name' => 'Project revision', 'description' => 'Admin edit', 'version' => 2, 'board_version' => 1]);
});

it('rejects stale comment edits and preserves the newer text', function (): void {
    [, , , , $task, $url] = assignedAlertTask($this);
    $this->post($url.'/comments', ['body' => 'Earlier comment'])->assertRedirect();
    $id = (int) DB::table('task_comments')->where('task_id', $task)->value('id');
    $path = "$url/comments/$id";
    $this->patch($path, ['body' => 'Current text', 'version' => 1])->assertRedirect();
    $this->patchJson($path, ['body' => 'Old draft', 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('comments.data.0.body', 'Current text')->where('comments.data.0.version', 2));
});

it('bounds a transliterated workspace slug and falls back for an empty transliteration', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    foreach ([str_repeat('Щ', 100), '🚀'] as $name) {
        $this->post('/workspaces', ['name' => $name])->assertRedirect();
        $row = DB::table('workspaces')->where('name', $name)->first();
        expect($row->slug)->toMatch('/^[a-z0-9-]+-[a-z0-9]{12}$/')
            ->and(strlen($row->slug))->toBeLessThanOrEqual(255);
        if ($name === '🚀') {
            expect($row->slug)->toStartWith('workspace-');
        }
    }
});

it('finds eligible users beyond the old member cap and enforces directory scope', function (): void {
    $owner = User::factory()->create(['name' => 'Owner']);
    $manager = User::factory()->create(['name' => 'Manager']);
    $outsider = User::factory()->create();
    $target = User::factory()->create(['name' => 'Zuri Late']);
    $unverified = User::factory()->unverified()->create(['name' => 'Zuri Unverified']);
    $w = createSpace($this, $owner, 'Searchable members');
    $p = createProject($this, $w, 'Directory test');
    $web = "/w/$w/member-options";
    $workspace = Workspace::findOrFail($w);
    $project = $workspace->projects()->findOrFail($p);
    $service = app(Memberships::class);
    foreach ([$target, $unverified, $manager] as $u) {
        $service->setWorkspace($workspace, $u->id, 'member');
    }
    $service->setProject($project, $manager->id, 'manager');
    $dummy = User::factory()->count(201)->sequence(fn ($seq) => ['name' => sprintf('Bulk %03d', $seq->index)])->create();
    DB::table('workspace_members')->insert($dummy->map(fn ($member) => ['workspace_id' => $w, 'user_id' => $member->id, 'role' => 'member'])->all());

    $this->getJson("$web?project_id=$p")->assertOk()->assertJsonCount(30, 'data')->assertJsonPath('more', true);
    $this->getJson("$web?project_id=$p&page=2")->assertOk()->assertJsonPath('page', 2);
    $this->getJson("$web?project_id=$p&search=Zuri%20Late")->assertOk()->assertExactJson([
        'data' => [['id' => $target->id, 'name' => 'Zuri Late']], 'more' => false, 'page' => 1,
    ]);
    $this->getJson("$web?search=Zuri")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $target->id);
    $this->actingAs($manager)->getJson("$web?search=Zuri")->assertForbidden();
    $this->getJson("$web?project_id=$p&search=Owner")->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($target)->getJson("$web?project_id=$p")->assertNotFound();
    $this->actingAs($outsider)->getJson("$web?project_id=$p")->assertNotFound();
});

it('surfaces older active invitations on a separate page and revokes only the selected link', function (): void {
    $owner = User::factory()->create();
    $w = createSpace($this, $owner, 'Paginated invites');
    $records = array_map(fn ($i) => [
        'workspace_id' => $w, 'email' => "pending-$i@example.test", 'role' => 'member',
        'token_hash' => hash('sha256', "local-$i"), 'invited_by' => $owner->id, 'expires_at' => now()->addDay(),
    ], range(1, 26));
    DB::table('workspace_invitations')->insert($records);
    $id = (int) DB::table('workspace_invitations')->where('email', 'pending-1@example.test')->value('id');
    $this->get("/w/$w/members")->assertInertia(fn (Assert $page) => $page->has('invites.data', 25)->where('invites.total', 26));
    $this->get("/w/$w/members?invites_page=2")->assertInertia(fn (Assert $page) => $page->where('invites.data.0.id', $id)->missing('invites.data.0.token_hash'));
    $this->post("/w/$w/invitations/$id/revoke")->assertRedirect();
    expect(DB::table('workspace_invitations')->whereNull('revoked_at')->count())->toBe(25);
    expect(DB::table('workspace_invitations')->where('id', $id)->value('revoked_at'))->not->toBeNull();
});

it('shows active assignments first and completed tasks on their own page', function (): void {
    [$owner, $member, $w, $p, $task, $url] = assignedAlertTask($this);
    foreach (range(1, 16) as $i) {
        DB::table('tasks')->insert([
            'project_id' => $p, 'created_by' => $owner->id, 'assigned_to' => $member->id,
            'title' => "Done $i", 'priority' => 'MEDIUM', 'status' => 'DONE', 'completed_at' => now(),
            'due_date' => '2026-11-01', 'position' => $i * 1024,
        ]);
    }
    $this->actingAs($member)->get("/w/$w/my-tasks")->assertInertia(fn (Assert $page) => $page->where('taskState', 'active')
        ->where('mine.total', 1)->where('mine.data.0.id', $task));
    $this->get("/w/$w/my-tasks?task_state=completed")->assertInertia(fn (Assert $page) => $page->where('taskState', 'completed')
        ->where('mine.total', 16)->where('mine.data.0.status', 'DONE'));
});
