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

        DB::table('admin_calendar_access_profiles')->updateOrInsert(
            ['code' => 'platform_admin_all'],
            [
                'id' => (string) (DB::table('admin_calendar_access_profiles')->where('code', 'platform_admin_all')->value('id') ?: Str::uuid()),
                'name' => 'Platform admin: acesso total',
                'description' => 'Perfil excepcional de calendar_account que le e executa acoes em todas as contas Outlook.',
                'can_read_own' => true,
                'can_write_own' => true,
                'can_read_team' => true,
                'can_write_team' => true,
                'can_read_sector' => true,
                'can_write_sector' => true,
                'can_read_all' => true,
                'can_write_all' => true,
                'updated_at' => now(),
                'created_at' => DB::table('admin_calendar_access_profiles')->where('code', 'platform_admin_all')->value('created_at') ?: now(),
            ],
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return;
        }

        DB::table('admin_calendar_access_profiles')->where('code', 'platform_admin_all')->delete();
    }
};
