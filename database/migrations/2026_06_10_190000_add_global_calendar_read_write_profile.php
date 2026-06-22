<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return;
        }

        $now = now();
        $existing = DB::table('admin_calendar_access_profiles')->where('code', 'global_read_write')->first();

        DB::table('admin_calendar_access_profiles')->updateOrInsert(
            ['code' => 'global_read_write'],
            [
                'id' => is_string($existing?->id ?? null) ? $existing->id : (string) Str::uuid(),
                'name' => 'Geral: leitura e escrita',
                'description' => 'Le e executa acoes em todas as Contas Outlook, sem depender de equipe ou setor.',
                'can_read_own' => true,
                'can_write_own' => true,
                'can_read_team' => true,
                'can_write_team' => true,
                'can_read_sector' => true,
                'can_write_sector' => true,
                'can_read_all' => true,
                'can_write_all' => true,
                'created_at' => $existing?->created_at ?? $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return;
        }

        DB::table('admin_calendar_access_profiles')->where('code', 'global_read_write')->delete();
    }
};
