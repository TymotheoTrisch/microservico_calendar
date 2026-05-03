<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('calendar_event_id')->constrained('calendar_events')->cascadeOnDelete();
            $table->string('provider', 100);
            $table->string('provider_event_id', 191);
            $table->string('link_status', 50)->default('linked');
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();

            $table->unique(['provider', 'provider_event_id'], 'event_links_provider_event_unique');
            $table->unique(['calendar_event_id', 'provider'], 'event_links_event_provider_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_links');
    }
};
