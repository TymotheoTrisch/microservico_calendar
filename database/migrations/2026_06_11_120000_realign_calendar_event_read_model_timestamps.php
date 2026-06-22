<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            update calendar_event_read_models read_model
               set starts_at = events.starts_at,
                   ends_at = events.ends_at,
                   deleted_at = events.deleted_at,
                   updated_at = now()
              from calendar_events events
             where events.id = read_model.calendar_event_id
               and (
                    read_model.starts_at is distinct from events.starts_at
                 or read_model.ends_at is distinct from events.ends_at
                 or read_model.deleted_at is distinct from events.deleted_at
               )
        SQL);
    }

    public function down(): void
    {
        // Data repair only; there is no safe inverse transformation.
    }
};
