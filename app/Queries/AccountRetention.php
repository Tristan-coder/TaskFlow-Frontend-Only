<?php

namespace App\Queries;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccountRetention
{
    public function blocksDeletion(User $user): bool
    {
        // Match retained TaskFlow records with restrictive user relations.
        foreach ([
            'workspace_members' => 'user_id',
            'activity_logs' => 'actor_id',
            'workspace_invitations' => 'invited_by',
            'projects' => 'created_by',
            'tasks' => 'created_by',
            'task_comments' => 'user_id',
        ] as $table => $column) {
            if (DB::table($table)->where($column, $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
