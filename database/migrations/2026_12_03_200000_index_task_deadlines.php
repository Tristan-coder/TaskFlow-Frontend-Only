<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX tasks_active_deadline_idx ON tasks (due_date, id)
            WHERE archived_at IS NULL AND assigned_to IS NOT NULL AND status <> 'DONE'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX tasks_active_deadline_idx');
    }
};
