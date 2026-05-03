<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('calendar_account_id')->nullable()->constrained('calendar_accounts')->nullOnDelete();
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
            $table->string('idempotency_key', 191)->nullable();
            $table->string('external_reference', 191)->nullable();
            $table->json('metadata')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['source_system', 'idempotency_key'], 'calendar_events_source_idempotency_unique');
            $table->index(['calendar_account_id', 'starts_at', 'ends_at'], 'calendar_events_account_time_index');
            $table->index(['event_type', 'status'], 'calendar_events_type_status_index');
            $table->index(['source_system', 'starts_at'], 'calendar_events_source_start_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
