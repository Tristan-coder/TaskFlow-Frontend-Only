<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_invitations', function (Blueprint $table): void {
            $table->boolean('delivery_pending')->default(false);
        });
        DB::statement('DROP INDEX workspace_open_invite');
        DB::statement('CREATE UNIQUE INDEX workspace_open_invite ON workspace_invitations (workspace_id,email) WHERE accepted_at IS NULL AND revoked_at IS NULL AND NOT delivery_pending');
        Schema::table('workspace_invitations', function (Blueprint $table): void {
            $table->index(['workspace_id', 'email', 'id'], 'workspace_invite_delivery_lookup');
        });
    }

    public function down(): void
    {
        // A previously staged link must not become redeemable on rollback.
        DB::table('workspace_invitations')->where('delivery_pending', true)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
        DB::statement('DROP INDEX workspace_open_invite');
        Schema::table('workspace_invitations', function (Blueprint $table): void {
            $table->dropIndex('workspace_invite_delivery_lookup');
            $table->dropColumn('delivery_pending');
        });
        DB::statement('CREATE UNIQUE INDEX workspace_open_invite ON workspace_invitations (workspace_id,email) WHERE accepted_at IS NULL AND revoked_at IS NULL');
    }
};
