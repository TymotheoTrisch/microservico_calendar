<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_event_read_models', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('calendar_event_id')->constrained('calendar_events')->cascadeOnDelete();
            $table->foreignUuid('calendar_account_id')->nullable()->constrained('calendar_accounts')->nullOnDelete();
            $table->string('provider_event_id', 191)->nullable();
            $table->string('owner_email', 190)->nullable();
            $table->string('team_code', 80)->nullable();
            $table->string('sector_code', 80)->nullable();
            $table->string('event_type', 50);
            $table->string('authority', 80);
            $table->string('source_system', 100);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('timezone', 80)->default('UTC');
            $table->boolean('is_all_day')->default(false);
            $table->string('status', 50)->default('active');
            $table->json('metadata')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->unique('calendar_event_id', 'calendar_event_read_models_event_unique');
            $table->index(['calendar_account_id', 'starts_at', 'ends_at'], 'calendar_event_read_models_account_period_index');
            $table->index(['owner_email', 'starts_at'], 'calendar_event_read_models_owner_period_index');
            $table->index(['team_code', 'sector_code', 'starts_at'], 'calendar_event_read_models_team_sector_period_index');
            $table->index(['event_type', 'status'], 'calendar_event_read_models_type_status_index');
            $table->index(['provider_event_id'], 'calendar_event_read_models_provider_event_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_event_read_models');
    }
};
