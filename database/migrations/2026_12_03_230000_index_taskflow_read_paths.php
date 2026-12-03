<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX tasks_archived_project_order ON tasks (project_id, id DESC) WHERE archived_at IS NOT NULL');
        DB::statement('CREATE INDEX tasks_live_assignee_state_order ON tasks (assigned_to, due_date, id) INCLUDE (project_id, status)
            WHERE archived_at IS NULL AND assigned_to IS NOT NULL');
        DB::statement("CREATE INDEX activity_task_latest ON activity_logs (project_id, subject_id, id DESC) WHERE subject_type = 'task'");
        DB::statement('CREATE INDEX notifications_recipient_timeline ON notifications (notifiable_type, notifiable_id, created_at DESC, id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX notifications_recipient_timeline, activity_task_latest, tasks_live_assignee_state_order, tasks_archived_project_order');
    }
};
