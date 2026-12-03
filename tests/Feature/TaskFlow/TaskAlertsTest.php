<?php

use App\Actions\TaskFlow\Memberships;
use App\Actions\TaskFlow\TaskAlerts;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function assignedAlertTask($client, ?string $dueDate = null): array
{
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $w = createSpace($client, $owner, 'Alert Studio');
    $p = createProject($client, $w, 'Alert Board');
    app(Memberships::class)->setWorkspace(Workspace::findOrFail($w), $member->id, 'member');
    $base = "/w/$w/projects/$p";
    $client->post($base.'/members', ['user_id' => $member->id, 'role' => 'member'])->assertRedirect();
    $client->post($base.'/tasks', ['title' => 'First draft', 'priority' => 'HIGH', 'due_date' => $dueDate])->assertRedirect();
    $id = (int) DB::table('tasks')->value('id');
    $url = $base.'/tasks/'.$id;
    $client->patch($url.'/assignee', ['user_id' => $member->id, 'version' => 1])->assertRedirect();

    return [$owner, $member, $w, $p, $id, $url];
}

it('delivers only meaningful changes and comments to the assignee with retry protection', function (): void {
    [$owner, $member, $w, $p, $id, $url] = assignedAlertTask($this);
    $this->patch($url, ['title' => 'First draft', 'priority' => 'HIGH', 'version' => 2])->assertRedirect();
    $this->assertDatabaseCount('jobs', 1);
    $this->patch($url, ['title' => 'Updated draft', 'priority' => 'HIGH', 'version' => 2])->assertRedirect();
    $this->patchJson($url.'/move', ['version' => 3, 'board_version' => 2, 'status' => 'TODO'])->assertOk();
    $this->patchJson($url.'/move', ['version' => 4, 'board_version' => 3, 'status' => 'IN_PROGRESS'])->assertOk();
    $this->post($url.'/comments', ['body' => 'A note from the owner'])->assertRedirect();
    $this->actingAs($member)->post($url.'/comments', ['body' => 'A note from the assignee'])->assertRedirect();
    $this->assertDatabaseCount('jobs', 4);

    $jobs = DB::table('jobs')->orderBy('id')->pluck('payload');
    foreach ($jobs as $payload) {
        $job = unserialize(json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['data']['command']);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
    }
    $this->assertDatabaseCount('notifications', 4);
    foreach ([TaskAlerts::DETAILS, TaskAlerts::STATUS, TaskAlerts::COMMENT] as $type) {
        $this->assertDatabaseHas('notifications', ['type' => $type, 'notifiable_id' => $member->id]);
    }
    $notification = DB::table('notifications')->where('type', TaskAlerts::COMMENT)->value('id');
    $this->actingAs($owner)->patch('/notifications/'.$notification.'/read')->assertNotFound();
    $this->actingAs($member)->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('items.total', 4));
    $this->patch('/notifications/'.$notification.'/read')->assertRedirect();
    expect(DB::table('notifications')->where('id', $notification)->value('read_at'))->not->toBeNull();
    $this->post('/notifications/read-all')->assertRedirect();
    expect(DB::table('notifications')->whereNull('read_at')->count())->toBe(0);

    $this->actingAs($owner)->post($url.'/comments', ['body' => 'Queued before removal'])->assertRedirect();
    $pending = DB::table('jobs')->latest('id')->value('payload');
    $this->delete("/w/$w/members/".$member->id)->assertRedirect();
    app()->call([unserialize(json_decode($pending, true, flags: JSON_THROW_ON_ERROR)['data']['command']), 'handle']);
    $this->assertDatabaseCount('notifications', 4);
    $this->actingAs($member)->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('items.total', 0));
});

it('reminds once per task, assignee and due date, and hides stale reminders', function (): void {
    $this->travelTo(Carbon::parse('2026-12-03 14:00:00', 'UTC'));
    [$owner, $member, $w, $p, $id, $url] = assignedAlertTask($this, '2026-12-04');
    foreach ([
        ['Old', '2026-12-02', 'TODO', $member->id, null],
        ['Too early', '2026-12-05', 'TODO', $member->id, null],
        ['No assignee', '2026-12-04', 'TODO', null, null],
        ['Done', '2026-12-04', 'DONE', $member->id, null],
        ['Archived', '2026-12-04', 'TODO', $member->id, now()],
    ] as $i => [$title, $date, $status, $assigned, $archive]) {
        DB::table('tasks')->insert([
            'project_id' => $p, 'created_by' => $owner->id, 'title' => $title, 'priority' => 'HIGH',
            'due_date' => $date, 'assigned_to' => $assigned, 'archived_at' => $archive,
            'status' => $status, 'completed_at' => $status === 'DONE' ? now() : null, 'position' => 10000 + $i,
        ]);
    }
    $this->artisan('taskflow:remind-deadlines')->expectsOutput('1 new deadline reminders.')->assertSuccessful();
    $this->artisan('taskflow:remind-deadlines')->expectsOutput('0 new deadline reminders.')->assertSuccessful();
    $n = DB::table('notifications')->value('id');
    $this->actingAs($member)->get('/notifications')->assertInertia(fn (Assert $page) => $page
        ->where('items.total', 1)->where('items.data.0.kind', 'Deadline reminder')->where('items.data.0.href', $url));

    $this->actingAs($owner)->patch($url, ['title' => 'First draft', 'priority' => 'HIGH', 'due_date' => '2026-12-03', 'version' => 2])->assertRedirect();
    $this->artisan('taskflow:remind-deadlines')->expectsOutput('1 new deadline reminders.')->assertSuccessful();
    $this->actingAs($member)->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('items.total', 1));
    $this->patch('/notifications/'.$n.'/read')->assertNotFound();
    $this->post('/notifications/read-all')->assertRedirect();
    expect(DB::table('notifications')->where('id', $n)->value('read_at'))->toBeNull();
    $this->patchJson($url.'/move', ['version' => 3, 'board_version' => 2, 'status' => 'DONE'])->assertOk();
    $this->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('items.total', 0));
});

it('rejects malformed task, assignment and comment fields without creating side effects', function (): void {
    [, $member, , , $id, $url] = assignedAlertTask($this);
    $this->patchJson($url, ['title' => '   ', 'priority' => 'INVALID', 'due_date' => '2026-02-30', 'version' => 2])
        ->assertUnprocessable()->assertJsonValidationErrors(['title', 'priority', 'due_date']);
    $this->patchJson($url, ['title' => 'Valid', 'priority' => 'HIGH', 'due_date' => '0000-01-01', 'version' => 2])
        ->assertUnprocessable()->assertJsonValidationErrors('due_date');
    $this->patchJson($url.'/assignee', ['version' => 2])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->postJson($url.'/comments', ['body' => str_repeat('a', 5001)])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->assertDatabaseHas('tasks', ['id' => $id, 'title' => 'First draft', 'assigned_to' => $member->id, 'version' => 2]);
    $this->assertDatabaseCount('task_comments', 0);
    $this->assertDatabaseCount('jobs', 1);
});
