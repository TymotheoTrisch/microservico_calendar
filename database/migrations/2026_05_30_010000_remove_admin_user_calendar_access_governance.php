<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('admin_user_calendar_access');

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (Schema::hasTable('admin_users') && Schema::hasColumn('admin_users', 'calendar_account_id')) {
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
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_users') && ! Schema::hasColumn('admin_users', 'calendar_account_id')) {
            Schema::table('admin_users', function (Blueprint $table): void {
                $table->uuid('calendar_account_id')->nullable();
            });
        }

        if (! Schema::hasTable('admin_user_calendar_access')) {
            Schema::create('admin_user_calendar_access', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->uuid('profile_id');
                $table->timestamps();
                $table->unique('user_id', 'admin_user_calendar_access_user_unique');
            });
        }
    }
};
