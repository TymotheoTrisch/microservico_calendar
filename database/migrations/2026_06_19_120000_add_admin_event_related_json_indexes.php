<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_payload_event_updated_idx ON sync_jobs ((payload->>'event_id'), updated_at DESC, created_at DESC) WHERE payload->>'event_id' IS NOT NULL AND status <> 'superseded'");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_payload_calendar_event_updated_idx ON sync_jobs ((payload->>'calendar_event_id'), updated_at DESC, created_at DESC) WHERE payload->>'calendar_event_id' IS NOT NULL AND status <> 'superseded'");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_payload_calendar_account_updated_idx ON sync_jobs ((payload->>'calendar_account_id'), updated_at DESC, created_at DESC) WHERE payload->>'calendar_account_id' IS NOT NULL AND status <> 'superseded'");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_payload_provider_event_updated_idx ON sync_jobs ((payload->>'provider_event_id'), updated_at DESC, created_at DESC) WHERE payload->>'provider_event_id' IS NOT NULL AND status <> 'superseded'");

        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_graph_payload_event_state_idx ON sync_jobs ((payload->>'event_id'), status, job_type) WHERE provider = 'microsoft_graph' AND payload->>'event_id' IS NOT NULL");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS sync_jobs_graph_payload_calendar_event_state_idx ON sync_jobs ((payload->>'calendar_event_id'), status, job_type) WHERE provider = 'microsoft_graph' AND payload->>'calendar_event_id' IS NOT NULL");

        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS audit_logs_metadata_event_created_idx ON audit_logs ((metadata->>'event_id'), created_at DESC) WHERE metadata->>'event_id' IS NOT NULL");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS audit_logs_metadata_calendar_event_created_idx ON audit_logs ((metadata->>'calendar_event_id'), created_at DESC) WHERE metadata->>'calendar_event_id' IS NOT NULL");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS audit_logs_metadata_provider_event_created_idx ON audit_logs ((metadata->>'provider_event_id'), created_at DESC) WHERE metadata->>'provider_event_id' IS NOT NULL");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS audit_logs_metadata_calendar_account_created_idx ON audit_logs ((metadata->>'calendar_account_id'), created_at DESC) WHERE metadata->>'calendar_account_id' IS NOT NULL");
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS audit_logs_entity_created_idx ON audit_logs (entity_type, entity_id, created_at DESC) WHERE entity_type IS NOT NULL AND entity_id IS NOT NULL');

        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS integration_errors_entity_occurred_idx ON integration_errors (entity_type, entity_id, occurred_at DESC, created_at DESC) WHERE entity_type IS NOT NULL AND entity_id IS NOT NULL');
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS integration_errors_payload_event_occurred_idx ON integration_errors ((payload->>'event_id'), occurred_at DESC, created_at DESC) WHERE payload->>'event_id' IS NOT NULL");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS integration_errors_payload_calendar_event_occurred_idx ON integration_errors ((payload->>'calendar_event_id'), occurred_at DESC, created_at DESC) WHERE payload->>'calendar_event_id' IS NOT NULL");
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS integration_errors_payload_provider_event_occurred_idx ON integration_errors ((payload->>'provider_event_id'), occurred_at DESC, created_at DESC) WHERE payload->>'provider_event_id' IS NOT NULL");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS integration_errors_payload_provider_event_occurred_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS integration_errors_payload_calendar_event_occurred_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS integration_errors_payload_event_occurred_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS integration_errors_entity_occurred_idx');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS audit_logs_entity_created_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS audit_logs_metadata_calendar_account_created_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS audit_logs_metadata_provider_event_created_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS audit_logs_metadata_calendar_event_created_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS audit_logs_metadata_event_created_idx');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_graph_payload_calendar_event_state_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_graph_payload_event_state_idx');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_payload_provider_event_updated_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_payload_calendar_account_updated_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_payload_calendar_event_updated_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS sync_jobs_payload_event_updated_idx');
    }
};
