<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('name', 100);
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->timestampTz('archived_at')->nullable();
            $t->timestampsTz();
        });
        Schema::create('workspace_members', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->enum('role', ['admin', 'member']);
            $t->timestampsTz();
            $t->unique(['workspace_id', 'user_id']);
            $t->index(['user_id', 'workspace_id']);
        });
        DB::statement('ALTER TABLE workspaces ADD CONSTRAINT owner_is_member FOREIGN KEY (id, owner_id) REFERENCES workspace_members (workspace_id, user_id) DEFERRABLE INITIALLY DEFERRED');
        Schema::create('workspace_invitations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $t->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $t->string('email');
            $t->enum('role', ['admin', 'member']);
            $t->string('token_hash', 64)->unique();
            $t->timestampTz('expires_at');
            $t->timestampTz('accepted_at')->nullable();
            $t->timestampTz('revoked_at')->nullable();
            $t->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX workspace_open_invite ON workspace_invitations (workspace_id,email) WHERE accepted_at IS NULL AND revoked_at IS NULL');
        Schema::create('projects', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('name', 100);
            $t->text('description')->nullable();
            $t->unsignedBigInteger('board_version')->default(1);
            $t->timestampTz('archived_at')->nullable();
            $t->timestampsTz();
            $t->unique(['workspace_id', 'id']);
            $t->index(['workspace_id', 'archived_at', 'id']);
        });
        Schema::create('project_members', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('workspace_id');
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('user_id');
            $t->enum('role', ['manager', 'member']);
            $t->timestampsTz();
            $t->unique(['project_id', 'user_id']);
            $t->index(['user_id', 'project_id']);
            $t->foreign(['workspace_id', 'project_id'])->references(['workspace_id', 'id'])->on('projects')->restrictOnDelete();
            $t->foreign(['workspace_id', 'user_id'])->references(['workspace_id', 'user_id'])->on('workspace_members')->restrictOnDelete();
        });
        Schema::create('tasks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->string('title', 140);
            $t->text('description')->nullable();
            $t->enum('status', ['TODO', 'IN_PROGRESS', 'IN_REVIEW', 'DONE']);
            $t->enum('priority', ['LOW', 'MEDIUM', 'HIGH', 'URGENT']);
            $t->date('due_date')->nullable();
            $t->bigInteger('position');
            $t->unsignedBigInteger('version')->default(1);
            $t->timestampTz('completed_at')->nullable();
            $t->timestampTz('archived_at')->nullable();
            $t->timestampsTz();
            $t->foreign(['project_id', 'assigned_to'])->references(['project_id', 'user_id'])->on('project_members')->restrictOnDelete();
            $t->index(['assigned_to', 'due_date']);
        });
        DB::statement('CREATE UNIQUE INDEX active_task_position ON tasks (project_id,status,position) WHERE archived_at IS NULL');
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT task_completion CHECK ((status = 'DONE') = (completed_at IS NOT NULL))");
        Schema::create('task_comments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('task_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->text('body');
            $t->timestampsTz();
            $t->index(['task_id', 'id']);
        });
        Schema::create('activity_logs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('subject_type', 30);
            $t->unsignedBigInteger('subject_id');
            $t->string('action', 60);
            $t->jsonb('metadata')->default('{}');
            $t->timestampTz('created_at');
            $t->foreign(['workspace_id', 'project_id'])->references(['workspace_id', 'id'])->on('projects')->restrictOnDelete();
            $t->index(['workspace_id', 'id']);
            $t->index(['project_id', 'id']);
        });
        Schema::create('notifications', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestampTz('read_at')->nullable();
            $t->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'activity_logs', 'task_comments', 'tasks', 'project_members', 'projects', 'workspace_invitations'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('ALTER TABLE workspaces DROP CONSTRAINT owner_is_member');
        Schema::dropIfExists('workspace_members');
        Schema::dropIfExists('workspaces');
    }
};
