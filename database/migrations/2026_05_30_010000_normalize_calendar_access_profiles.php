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
        $oldGlobalId = DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_admin')->value('id');
        $newGlobalId = DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_access')->value('id');

        if ($newGlobalId === null && $oldGlobalId !== null) {
            DB::table('admin_calendar_access_profiles')
                ->where('id', $oldGlobalId)
                ->update([
                    'code' => 'calendar_global_access',
                    'name' => 'Todos os calendarios: leitura e operacao',
                    'description' => 'Permite visualizar e operar todas as Contas Outlook e eventos.',
                    'can_read_own' => true,
                    'can_write_own' => true,
                    'can_read_team' => true,
                    'can_write_team' => true,
                    'can_read_sector' => true,
                    'can_write_sector' => true,
                    'can_read_all' => true,
                    'can_write_all' => true,
                    'updated_at' => $now,
                ]);

            $newGlobalId = $oldGlobalId;
        }

        if ($newGlobalId === null) {
            $newGlobalId = (string) Str::uuid();
            DB::table('admin_calendar_access_profiles')->insert([
                'id' => $newGlobalId,
                'code' => 'calendar_global_access',
                'name' => 'Todos os calendarios: leitura e operacao',
                'description' => 'Permite visualizar e operar todas as Contas Outlook e eventos.',
                'can_read_own' => true,
                'can_write_own' => true,
                'can_read_team' => true,
                'can_write_team' => true,
                'can_read_sector' => true,
                'can_write_sector' => true,
                'can_read_all' => true,
                'can_write_all' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($oldGlobalId !== null && $oldGlobalId !== $newGlobalId) {
            if (Schema::hasTable('calendar_accounts') && Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
                DB::table('calendar_accounts')
                    ->where('calendar_access_profile_id', $oldGlobalId)
                    ->update(['calendar_access_profile_id' => $newGlobalId, 'updated_at' => $now]);
            }

            DB::table('admin_calendar_access_profiles')->where('id', $oldGlobalId)->delete();
        }

        $platformProfileId = DB::table('admin_calendar_access_profiles')->where('code', 'platform_admin_all')->value('id');

        if ($platformProfileId !== null && Schema::hasTable('calendar_accounts') && Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
            DB::table('calendar_accounts')
                ->where('calendar_access_profile_id', $platformProfileId)
                ->update(['calendar_access_profile_id' => $newGlobalId, 'updated_at' => $now]);
        }

        DB::table('admin_calendar_access_profiles')
            ->whereIn('code', ['platform_admin_all', 'platform_admin', 'security_admin', 'sync_operator', 'operations_viewer'])
            ->delete();
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return;
        }

        DB::table('admin_calendar_access_profiles')
            ->where('code', 'calendar_global_access')
            ->update([
                'code' => 'calendar_global_admin',
                'name' => 'Calendar global: acesso total',
                'description' => 'Acesso global a todos os calendarios e operacoes.',
                'updated_at' => now(),
            ]);
    }
};
