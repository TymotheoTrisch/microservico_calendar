<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('calendar_accounts') || ! Schema::hasColumn('calendar_accounts', 'admin_access_profile_id')) {
            return;
        }

        DB::statement('alter table calendar_accounts drop constraint if exists calendar_accounts_admin_access_profile_fk');
        DB::statement('drop index if exists calendar_accounts_admin_access_profile_id_index');

        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->dropColumn('admin_access_profile_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('calendar_accounts') || Schema::hasColumn('calendar_accounts', 'admin_access_profile_id')) {
            return;
        }

        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->uuid('admin_access_profile_id')->nullable()->after('organization_resolution_source');
        });

        try {
            Schema::table('calendar_accounts', function (Blueprint $table): void {
                $table->foreign('admin_access_profile_id', 'calendar_accounts_admin_access_profile_fk')
                    ->references('id')
                    ->on('admin_calendar_access_profiles')
                    ->nullOnDelete();
            });
        } catch (Throwable) {
            // Rollback compatibility only; the final forward schema intentionally has no account-side profile.
        }
    }
};
