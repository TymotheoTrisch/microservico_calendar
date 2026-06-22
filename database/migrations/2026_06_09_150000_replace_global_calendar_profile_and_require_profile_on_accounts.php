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
        $replacementId = DB::table('admin_calendar_access_profiles')->where('code', 'own_write_team_read')->value('id');

        if (! is_string($replacementId)) {
            $replacementId = (string) Str::uuid();

            DB::table('admin_calendar_access_profiles')->insert([
                'id' => $replacementId,
                'code' => 'own_write_team_read',
                'name' => 'Propria escrita + equipe leitura',
                'description' => 'Le e escreve na propria conta Outlook; visualiza contas da mesma equipe.',
                'can_read_own' => true,
                'can_write_own' => true,
                'can_read_team' => true,
                'can_write_team' => false,
                'can_read_sector' => false,
                'can_write_sector' => false,
                'can_read_all' => false,
                'can_write_all' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('calendar_accounts') && Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
            $globalId = DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_access')->value('id');

            if (is_string($globalId)) {
                DB::table('calendar_accounts')
                    ->where('calendar_access_profile_id', $globalId)
                    ->update([
                        'calendar_access_profile_id' => $replacementId,
                        'updated_at' => $now,
                    ]);
            }

            $homeOfficeDefaultId = DB::table('admin_calendar_access_profiles')->where('code', 'own_read_write')->value('id');

            if (is_string($homeOfficeDefaultId)) {
                DB::table('calendar_accounts')
                    ->whereNull('calendar_access_profile_id')
                    ->where('source_system', 'home_office')
                    ->update([
                        'calendar_access_profile_id' => $homeOfficeDefaultId,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('calendar_accounts')
                ->whereNull('calendar_access_profile_id')
                ->where('source_system', 'calendar_global')
                ->update([
                    'calendar_access_profile_id' => $replacementId,
                    'updated_at' => $now,
                ]);
        }

        DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_access')->delete();
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return;
        }

        $now = now();

        if (! DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_access')->exists()) {
            DB::table('admin_calendar_access_profiles')->insert([
                'id' => (string) Str::uuid(),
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

        DB::table('admin_calendar_access_profiles')->where('code', 'own_write_team_read')->delete();
    }
};
