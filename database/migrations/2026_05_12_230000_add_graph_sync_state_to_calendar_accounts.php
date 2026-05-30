<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('calendar_accounts', 'requires_resync')) {
                $table->boolean('requires_resync')->default(false)->after('sync_enabled');
            }

            if (! Schema::hasColumn('calendar_accounts', 'checkpoint_status')) {
                $table->string('checkpoint_status', 40)->default('valid')->after('requires_resync');
            }

            if (! Schema::hasColumn('calendar_accounts', 'sync_mode')) {
                $table->string('sync_mode', 40)->nullable()->after('checkpoint_status');
            }

            if (! Schema::hasColumn('calendar_accounts', 'last_successful_sync_at')) {
                $table->timestampTz('last_successful_sync_at')->nullable()->after('last_synced_at');
            }

            if (! Schema::hasColumn('calendar_accounts', 'last_failed_sync_at')) {
                $table->timestampTz('last_failed_sync_at')->nullable()->after('last_successful_sync_at');
            }

            if (! Schema::hasColumn('calendar_accounts', 'last_sync_error_code')) {
                $table->string('last_sync_error_code', 120)->nullable()->after('last_failed_sync_at');
            }

            if (! Schema::hasColumn('calendar_accounts', 'last_sync_error_message')) {
                $table->text('last_sync_error_message')->nullable()->after('last_sync_error_code');
            }

            $table->index(['requires_resync', 'checkpoint_status'], 'calendar_accounts_resync_checkpoint_index');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->dropIndex('calendar_accounts_resync_checkpoint_index');

            foreach ([
                'last_sync_error_message',
                'last_sync_error_code',
                'last_failed_sync_at',
                'last_successful_sync_at',
                'sync_mode',
                'checkpoint_status',
                'requires_resync',
            ] as $column) {
                if (Schema::hasColumn('calendar_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
