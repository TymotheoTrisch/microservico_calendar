<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            create unique index if not exists calendar_events_active_graph_external_reference_unique
                on calendar_events (calendar_account_id, external_reference)
                where source_system = 'microsoft_graph'
                    and external_reference is not null
                    and deleted_at is null
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('drop index if exists calendar_events_active_graph_external_reference_unique');
    }
};
