<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_event_read_models', function (Blueprint $table): void {
            $table->string('team_name', 150)->nullable()->after('team_code');
            $table->string('sector_name', 150)->nullable()->after('sector_code');
            $table->string('leader_email', 190)->nullable()->after('sector_name');
            $table->string('organization_resolution_status', 40)->nullable()->after('leader_email');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_event_read_models', function (Blueprint $table): void {
            $table->dropColumn([
                'team_name',
                'sector_name',
                'leader_email',
                'organization_resolution_status',
            ]);
        });
    }
};
