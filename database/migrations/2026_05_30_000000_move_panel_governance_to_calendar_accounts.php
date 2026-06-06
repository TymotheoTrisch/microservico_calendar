<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('calendar_accounts', 'panel_access_enabled')) {
                $table->boolean('panel_access_enabled')->default(false)->after('sync_enabled');
            }

            if (! Schema::hasColumn('calendar_accounts', 'panel_access_status')) {
                $table->string('panel_access_status', 40)->default('active')->after('panel_access_enabled');
            }

            if (! Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
                $table->uuid('calendar_access_profile_id')->nullable()->after('panel_access_status');
            }

            if (! Schema::hasColumn('calendar_accounts', 'panel_access_notes')) {
                $table->text('panel_access_notes')->nullable()->after('calendar_access_profile_id');
            }

            if (! Schema::hasColumn('calendar_accounts', 'last_panel_login_at')) {
                $table->timestampTz('last_panel_login_at')->nullable()->after('panel_access_notes');
            }

            if (! Schema::hasColumn('calendar_accounts', 'entra_object_id')) {
                $table->string('entra_object_id', 191)->nullable()->after('last_panel_login_at');
            }

            if (! Schema::hasColumn('calendar_accounts', 'entra_tenant_id')) {
                $table->string('entra_tenant_id', 191)->nullable()->after('entra_object_id');
            }
        });

        Schema::table('calendar_accounts', function (Blueprint $table): void {
            if (Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
                $table->foreign('calendar_access_profile_id', 'calendar_accounts_access_profile_fk')
                    ->references('id')
                    ->on('admin_calendar_access_profiles')
                    ->nullOnDelete();
            }

            $table->index(['panel_access_enabled', 'panel_access_status'], 'calendar_accounts_panel_access_idx');
            $table->index('entra_object_id', 'calendar_accounts_entra_object_idx');
        });

        Schema::table('admin_sessions', function (Blueprint $table): void {
            if (! Schema::hasColumn('admin_sessions', 'calendar_account_id')) {
                $table->uuid('calendar_account_id')->nullable()->after('user_id');
            }

            if (! Schema::hasColumn('admin_sessions', 'auth_mode')) {
                $table->string('auth_mode', 60)->default('local_bootstrap')->after('calendar_account_id');
            }
        });

        Schema::table('admin_sessions', function (Blueprint $table): void {
            if (Schema::hasColumn('admin_sessions', 'calendar_account_id')) {
                $table->foreign('calendar_account_id', 'admin_sessions_calendar_account_fk')
                    ->references('id')
                    ->on('calendar_accounts')
                    ->nullOnDelete();
                $table->index(['calendar_account_id', 'expires_at', 'revoked_at'], 'admin_sessions_calendar_account_idx');
                $table->index('auth_mode', 'admin_sessions_auth_mode_idx');
            }
        });

        if (Schema::hasTable('admin_users') && Schema::hasTable('admin_user_calendar_access')) {
            DB::table('admin_users')
                ->join('admin_user_calendar_access', 'admin_user_calendar_access.user_id', '=', 'admin_users.id')
                ->whereNotNull('admin_users.calendar_account_id')
                ->orderBy('admin_users.updated_at')
                ->select([
                    'admin_users.calendar_account_id',
                    'admin_users.status',
                    'admin_users.disabled_at',
                    'admin_users.last_login_at',
                    'admin_users.entra_object_id',
                    'admin_users.entra_tenant_id',
                    'admin_user_calendar_access.profile_id',
                ])
                ->chunk(100, function ($rows): void {
                    foreach ($rows as $row) {
                        DB::table('calendar_accounts')
                            ->where('id', $row->calendar_account_id)
                            ->update([
                                'panel_access_enabled' => $row->status === 'active' && $row->disabled_at === null,
                                'panel_access_status' => $row->status === 'active' && $row->disabled_at === null ? 'active' : 'disabled',
                                'calendar_access_profile_id' => $row->profile_id,
                                'last_panel_login_at' => $row->last_login_at,
                                'entra_object_id' => $row->entra_object_id,
                                'entra_tenant_id' => $row->entra_tenant_id,
                                'updated_at' => now(),
                            ]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('admin_sessions', function (Blueprint $table): void {
            if (Schema::hasColumn('admin_sessions', 'calendar_account_id')) {
                $table->dropForeign('admin_sessions_calendar_account_fk');
                $table->dropIndex('admin_sessions_calendar_account_idx');
                $table->dropColumn('calendar_account_id');
            }

            if (Schema::hasColumn('admin_sessions', 'auth_mode')) {
                $table->dropIndex('admin_sessions_auth_mode_idx');
                $table->dropColumn('auth_mode');
            }
        });

        Schema::table('calendar_accounts', function (Blueprint $table): void {
            if (Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
                $table->dropForeign('calendar_accounts_access_profile_fk');
            }

            if (Schema::hasColumn('calendar_accounts', 'panel_access_enabled')) {
                $table->dropIndex('calendar_accounts_panel_access_idx');
            }

            if (Schema::hasColumn('calendar_accounts', 'entra_object_id')) {
                $table->dropIndex('calendar_accounts_entra_object_idx');
            }

            foreach ([
                'panel_access_enabled',
                'panel_access_status',
                'calendar_access_profile_id',
                'panel_access_notes',
                'last_panel_login_at',
                'entra_object_id',
                'entra_tenant_id',
            ] as $column) {
                if (Schema::hasColumn('calendar_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
