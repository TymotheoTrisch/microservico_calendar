<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_errors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider', 100);
            $table->string('operation_type', 120);
            $table->string('entity_type', 120)->nullable();
            $table->string('entity_id', 191)->nullable();
            $table->string('source_system', 100)->nullable();
            $table->string('error_code', 120);
            $table->text('error_message');
            $table->json('payload')->nullable();
            $table->boolean('retryable')->default(true);
            $table->timestampTz('occurred_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index(['provider', 'occurred_at'], 'integration_errors_provider_occurred_index');
            $table->index(['error_code', 'retryable'], 'integration_errors_code_retryable_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_errors');
    }
};
