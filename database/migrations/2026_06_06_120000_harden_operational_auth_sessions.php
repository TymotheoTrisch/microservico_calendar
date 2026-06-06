<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $needsColumns = ! Schema::hasColumn('auth_sessions', 'session_chain_id');

        if ($needsColumns) {
            Schema::table('auth_sessions', function (Blueprint $table): void {
                $table->uuid('session_chain_id')->nullable();
                $table->uuid('parent_session_id')->nullable();
                $table->timestampTz('absolute_expires_at')->nullable();
            });
        }

        DB::table('auth_sessions')
            ->whereNull('session_chain_id')
            ->update([
                'session_chain_id' => DB::raw('id'),
                'absolute_expires_at' => DB::raw('COALESCE(refresh_expires_at, expires_at)'),
            ]);

        if ($needsColumns) {
            Schema::table('auth_sessions', function (Blueprint $table): void {
                $table->uuid('session_chain_id')->nullable(false)->change();
                $table->timestampTz('absolute_expires_at')->nullable(false)->change();
                $table->foreign('parent_session_id')->references('id')->on('auth_sessions')->nullOnDelete();
                $table->index('session_chain_id');
                $table->index('absolute_expires_at');
            });
        }

        DB::statement('DROP INDEX IF EXISTS api_consumer_credentials_credential_id_index');
        DB::statement('DROP INDEX IF EXISTS auth_sessions_token_hash_index');
    }

    public function down(): void
    {
        Schema::table('auth_sessions', function (Blueprint $table): void {
            $table->dropForeign(['parent_session_id']);
            $table->dropIndex(['session_chain_id']);
            $table->dropIndex(['absolute_expires_at']);
            $table->dropColumn(['session_chain_id', 'parent_session_id', 'absolute_expires_at']);
        });
    }
};
