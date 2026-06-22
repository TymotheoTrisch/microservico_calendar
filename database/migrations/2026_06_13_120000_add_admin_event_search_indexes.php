<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS calendar_events_title_trgm_idx ON calendar_events USING gin (lower(title) gin_trgm_ops)');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS calendar_events_owner_email_trgm_idx ON calendar_events USING gin (lower(owner_email) gin_trgm_ops)');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS calendar_events_external_reference_trgm_idx ON calendar_events USING gin (lower(external_reference) gin_trgm_ops)');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS event_links_provider_event_id_trgm_idx ON event_links USING gin (lower(provider_event_id) gin_trgm_ops)');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS calendar_events_status_starts_idx ON calendar_events (status, starts_at)');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS calendar_events_sector_start_idx ON calendar_events (sector_code, starts_at)');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS event_links_provider_status_event_idx ON event_links (provider, link_status, calendar_event_id)');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS event_links_provider_status_event_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS calendar_events_sector_start_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS calendar_events_status_starts_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS event_links_provider_event_id_trgm_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS calendar_events_external_reference_trgm_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS calendar_events_owner_email_trgm_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS calendar_events_title_trgm_idx');
    }
};
