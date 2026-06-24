<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS calendar_event_read_models_active_period_order_idx
            ON calendar_event_read_models (starts_at, ends_at, owner_email, created_at, calendar_event_id)
            WHERE deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS calendar_event_read_models_active_period_order_idx');
    }
};
