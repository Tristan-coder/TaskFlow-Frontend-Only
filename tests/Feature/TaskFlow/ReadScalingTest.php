<?php

use App\Actions\TaskFlow\Memberships;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('separates dashboard and My Tasks queries and keeps tenant totals exact', function (): void {
    [$owner, $member, $w, $p, $task, $url] = assignedAlertTask($this, now('UTC')->subDay()->toDateString());
    $invisible = createProject($this, $w, 'Private metrics must stay private');
    $this->post("/w/$w/projects/$invisible/tasks", ['title' => 'Not in member totals', 'priority' => 'HIGH'])->assertRedirect();
    $this->actingAs($member)->get("/w/$w")->assertInertia(fn (Assert $page) => $page
        ->where('metrics.projects', 1)->where('metrics.tasks', 1)->where('metrics.assigned', 1)
        ->where('metrics.overdue', 1)->where('metrics.statuses.TODO', 1)->where('mine', null));
    $this->get("/w/$w/my-tasks")->assertInertia(fn (Assert $page) => $page
        ->where('metrics', null)->where('projects', null)->where('mine.data.0.id', $task));
    $this->patchJson($url.'/move', ['version' => 2, 'board_version' => 2, 'status' => 'DONE'])->assertOk();
    $this->get("/w/$w")->assertInertia(fn (Assert $page) => $page->where('metrics.overdue', 0)->where('metrics.done', 1));
});

it('bounds board and detail payloads but keeps a late-page assignee visible and searchable', function (): void {
    $owner = User::factory()->create(['name' => 'Owner']);
    $outsideProject = User::factory()->create(['name' => 'Zuri Not in Project']);
    $target = User::factory()->create(['name' => 'Zuri Assignee']);
    $outsideTenant = User::factory()->create();
    $w = createSpace($this, $owner, 'Roster scale');
    $p = createProject($this, $w, 'Roster board');
    $base = "/w/$w/projects/$p";
    $workspace = Workspace::findOrFail($w);
    $project = $workspace->projects()->findOrFail($p);
    $membership = app(Memberships::class);
    foreach ([$outsideProject, $target] as $user) {
        $membership->setWorkspace($workspace, $user->id, 'member');
    }
    $membership->setProject($project, $target->id, 'member');
    $others = User::factory()->count(40)->sequence(fn ($seq) => ['name' => sprintf('Candidate %03d', $seq->index)])->create();
    DB::table('workspace_members')->insert($others->map(fn ($user) => [
        'workspace_id' => $w, 'user_id' => $user->id, 'role' => 'member',
    ])->all());
    DB::table('project_members')->insert($others->map(fn ($user) => [
        'workspace_id' => $w, 'project_id' => $p, 'user_id' => $user->id, 'role' => 'member',
    ])->all());

    $this->post("$base/tasks", ['title' => 'Visible assignee', 'priority' => 'HIGH'])->assertRedirect();
    $task = (int) DB::table('tasks')->where('project_id', $p)->value('id');
    $url = "$base/tasks/$task";
    $this->patch("$url/assignee", ['version' => 1, 'user_id' => $target->id])->assertRedirect();
    $this->get("$base/board?priority=HIGH")->assertInertia(fn (Assert $page) => $page
        ->has('members.data', 30)->where('boardMembers.0.id', $target->id)
        ->where('columns.TODO.total', 1)->where('columns.DONE.total', 0));
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('assignmentOptions.data', 30)->where('assignee.id', $target->id)->missing('members'));
    $endpoint = "/w/$w/member-options?scope=project&project_id=$p&search=Zuri";
    $this->getJson($endpoint)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $target->id);
    $this->actingAs($target)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('assignmentOptions', null)->where('assignee.id', $target->id));
    $this->getJson($endpoint)->assertForbidden();
    $this->actingAs($outsideTenant)->getJson($endpoint)->assertNotFound();
});

it('keeps task buckets transactionally consistent on edits, archive, restore and rollback', function (): void {
    [$owner, $member, $w, $p, $task, $url] = assignedAlertTask($this);
    $overdue = now('UTC')->subDay()->toDateString();
    $this->patch($url, ['title' => 'Due now', 'priority' => 'HIGH', 'due_date' => $overdue, 'version' => 2])->assertRedirect();
    $this->get("/w/$w")->assertInertia(fn (Assert $page) => $page
        ->where('metrics.overdue', 1)->where('projects.data.0.total', 1)->where('projects.data.0.done', 0));

    $this->post("$url/archive")->assertRedirect();
    $this->get("/w/$w")->assertInertia(fn (Assert $page) => $page
        ->where('metrics.tasks', 0)->where('metrics.overdue', 0)->where('projects.data.0.total', 0));

    $this->post("$url/restore")->assertRedirect();
    $this->get("/w/$w")->assertInertia(fn (Assert $page) => $page
        ->where('metrics.overdue', 1)->where('projects.data.0.total', 1));

    try {
        DB::transaction(function () use ($task): void {
            DB::table('tasks')->where('id', $task)->update(['status' => 'DONE', 'completed_at' => now()]);
            throw new RuntimeException('Abort the fixture write.');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Abort the fixture write.');
    }

    $this->assertDatabaseHas('project_task_buckets', ['project_id' => $p, 'due_day' => $overdue, 'status' => 'TODO', 'task_count' => 1]);
    $this->assertDatabaseMissing('project_task_buckets', ['project_id' => $p, 'status' => 'DONE']);
});
