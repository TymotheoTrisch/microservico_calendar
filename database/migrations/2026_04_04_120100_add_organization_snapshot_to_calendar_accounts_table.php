<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->string('team_name', 150)->nullable()->after('team_code');
            $table->string('sector_name', 150)->nullable()->after('sector_code');
            $table->string('leader_email', 190)->nullable()->after('sector_name');
            $table->json('external_identifiers')->nullable()->after('leader_email');
            $table->string('organization_resolution_status', 40)->default('pending')->after('external_identifiers');
            $table->string('organization_resolution_source', 80)->default('unresolved')->after('organization_resolution_status');
            $table->timestampTz('organization_resolved_at')->nullable()->after('organization_resolution_source');

            $table->index(
                ['organization_resolution_status', 'team_code', 'sector_code'],
                'calendar_accounts_org_resolution_team_sector_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->dropIndex('calendar_accounts_org_resolution_team_sector_index');
            $table->dropColumn([
                'team_name',
                'sector_name',
                'leader_email',
                'external_identifiers',
                'organization_resolution_status',
                'organization_resolution_source',
                'organization_resolved_at',
            ]);
        });
    }
};
