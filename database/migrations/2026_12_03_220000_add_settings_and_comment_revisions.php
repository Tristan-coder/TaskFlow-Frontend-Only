<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['workspaces', 'projects', 'task_comments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedBigInteger('version')->default(1);
            });
        }
    }

    public function down(): void
    {
        foreach (['workspaces', 'projects', 'task_comments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('version');
            });
        }
    }
};
