<?php

namespace App\Actions\TaskFlow;

use Illuminate\Support\Facades\DB;

class Audit
{
    public function record(int $workspace, int $actor, string $action, string $kind, int $subject, ?int $project = null): int
    {
        return (int) DB::table('activity_logs')->insertGetId([
            'workspace_id' => $workspace, 'project_id' => $project, 'actor_id' => $actor,
            'action' => $action, 'subject_type' => $kind, 'subject_id' => $subject, 'created_at' => now(),
        ]);
    }
}
