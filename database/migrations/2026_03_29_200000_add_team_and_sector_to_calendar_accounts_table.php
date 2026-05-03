<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->string('team_code', 80)->nullable()->after('provider_calendar_id');
            $table->string('sector_code', 80)->nullable()->after('team_code');

            $table->index(['team_code', 'sector_code'], 'calendar_accounts_team_sector_index');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            $table->dropIndex('calendar_accounts_team_sector_index');
            $table->dropColumn(['team_code', 'sector_code']);
        });
    }
};
