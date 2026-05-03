<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source_system', 100);
            $table->string('owner_email', 190);
            $table->string('provider', 100);
            $table->string('provider_account_id', 190)->nullable();
            $table->string('provider_calendar_id', 190)->nullable();
            $table->boolean('sync_enabled')->default(true);
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['provider', 'provider_account_id'], 'calendar_accounts_provider_account_unique');
            $table->index(['owner_email', 'provider'], 'calendar_accounts_owner_provider_index');
            $table->index(['source_system', 'sync_enabled'], 'calendar_accounts_source_sync_enabled_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_accounts');
    }
};
