<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_users') || ! Schema::hasTable('calendar_accounts')) {
            return;
        }

        if (! Schema::hasColumn('admin_users', 'calendar_account_id')) {
            Schema::table('admin_users', function (Blueprint $table): void {
                $table->uuid('calendar_account_id')->nullable()->after('entra_tenant_id');
            });
        }

        try {
            Schema::table('admin_users', function (Blueprint $table): void {
                $table->foreign('calendar_account_id', 'admin_users_calendar_account_fk')
                    ->references('id')
                    ->on('calendar_accounts')
                    ->nullOnDelete();
            });
        } catch (Throwable) {
            // Some local databases already have the FK from a previous repair.
        }

        try {
            Schema::table('admin_users', function (Blueprint $table): void {
                $table->unique('calendar_account_id', 'admin_users_calendar_account_unique');
            });
        } catch (Throwable) {
            // PostgreSQL allows repeated NULLs. Ignore duplicate index creation in repaired DBs.
        }

        if (Schema::hasTable('admin_calendar_access_profiles')) {
            DB::table('admin_calendar_access_profiles')->updateOrInsert(
                ['code' => 'calendar_global_admin'],
                [
                    'id' => (string) (DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_admin')->value('id') ?: Str::uuid()),
                    'name' => 'Calendar global: acesso total',
                    'description' => 'Perfil de calendario para leitura, escrita, sync e telemetry em todas as contas Outlook.',
                    'can_read_own' => true,
                    'can_write_own' => true,
                    'can_read_team' => true,
                    'can_write_team' => true,
                    'can_read_sector' => true,
                    'can_write_sector' => true,
                    'can_read_all' => true,
                    'can_write_all' => true,
                    'created_at' => DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_admin')->value('created_at') ?: now(),
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_calendar_access_profiles')) {
            DB::table('admin_calendar_access_profiles')->where('code', 'calendar_global_admin')->delete();
        }

        if (! Schema::hasTable('admin_users') || ! Schema::hasColumn('admin_users', 'calendar_account_id')) {
            return;
        }

        try {
            Schema::table('admin_users', function (Blueprint $table): void {
                $table->dropForeign('admin_users_calendar_account_fk');
            });
        } catch (Throwable) {
        }

        try {
            Schema::table('admin_users', function (Blueprint $table): void {
                $table->dropUnique('admin_users_calendar_account_unique');
            });
        } catch (Throwable) {
        }

        Schema::table('admin_users', function (Blueprint $table): void {
            $table->dropColumn('calendar_account_id');
        });
    }
};
