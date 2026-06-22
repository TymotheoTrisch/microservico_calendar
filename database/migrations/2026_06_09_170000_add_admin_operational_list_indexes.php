<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_updated_created_idx ON sync_jobs (updated_at, created_at)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_status_updated_created_idx ON sync_jobs (status, updated_at, created_at)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_account_updated_created_idx ON sync_jobs (calendar_account_id, updated_at, created_at)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_checkpoints_account_provider_updated_idx ON sync_checkpoints (calendar_account_id, provider, updated_at)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS audit_logs_created_idx ON audit_logs (created_at)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS integration_errors_occurred_created_idx ON integration_errors (occurred_at, created_at)');

            return;
        }

        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->index(['updated_at', 'created_at'], 'sync_jobs_updated_created_idx');
            $table->index(['status', 'updated_at', 'created_at'], 'sync_jobs_status_updated_created_idx');
            $table->index(['calendar_account_id', 'updated_at', 'created_at'], 'sync_jobs_account_updated_created_idx');
        });

        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->index(['calendar_account_id', 'provider', 'updated_at'], 'sync_checkpoints_account_provider_updated_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->index(['created_at'], 'audit_logs_created_idx');
        });

        Schema::table('integration_errors', function (Blueprint $table): void {
            $table->index(['occurred_at', 'created_at'], 'integration_errors_occurred_created_idx');
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS integration_errors_occurred_created_idx');
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS audit_logs_created_idx');
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_checkpoints_account_provider_updated_idx');
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_account_updated_created_idx');
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_status_updated_created_idx');
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_updated_created_idx');

            return;
        }

        Schema::table('integration_errors', function (Blueprint $table): void {
            $table->dropIndex('integration_errors_occurred_created_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('audit_logs_created_idx');
        });

        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->dropIndex('sync_checkpoints_account_provider_updated_idx');
        });

        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->dropIndex('sync_jobs_account_updated_created_idx');
            $table->dropIndex('sync_jobs_status_updated_created_idx');
            $table->dropIndex('sync_jobs_updated_created_idx');
        });
    }
};
