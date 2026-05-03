<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table): void {
            $table->string('owner_email', 190)->nullable()->after('calendar_account_id');
            $table->string('team_code', 80)->nullable()->after('owner_email');
            $table->string('team_name', 150)->nullable()->after('team_code');
            $table->string('sector_code', 80)->nullable()->after('team_name');
            $table->string('sector_name', 150)->nullable()->after('sector_code');
            $table->string('leader_email', 190)->nullable()->after('sector_name');
            $table->string('organization_resolution_status', 40)->nullable()->after('leader_email');

            $table->index(['team_code', 'sector_code', 'starts_at'], 'calendar_events_team_sector_start_index');
            $table->index(['owner_email', 'starts_at'], 'calendar_events_owner_start_index');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_events', function (Blueprint $table): void {
            $table->dropIndex('calendar_events_team_sector_start_index');
            $table->dropIndex('calendar_events_owner_start_index');
            $table->dropColumn([
                'owner_email',
                'team_code',
                'team_name',
                'sector_code',
                'sector_name',
                'leader_email',
                'organization_resolution_status',
            ]);
        });
    }
};
