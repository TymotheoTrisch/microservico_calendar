<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table): void {
            if (! Schema::hasColumn('admin_users', 'password_hash')) {
                $table->string('password_hash')->nullable()->after('status');
            }

            if (! Schema::hasColumn('admin_users', 'password_changed_at')) {
                $table->timestampTz('password_changed_at')->nullable()->after('password_hash');
            }

            if (! Schema::hasColumn('admin_users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false)->after('password_changed_at');
            }

            if (! Schema::hasColumn('admin_users', 'failed_login_attempts')) {
                $table->unsignedInteger('failed_login_attempts')->default(0)->after('last_login_at');
            }

            if (! Schema::hasColumn('admin_users', 'locked_until')) {
                $table->timestampTz('locked_until')->nullable()->after('failed_login_attempts');
            }
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table): void {
            foreach (['locked_until', 'failed_login_attempts', 'must_change_password', 'password_changed_at', 'password_hash'] as $column) {
                if (Schema::hasColumn('admin_users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
