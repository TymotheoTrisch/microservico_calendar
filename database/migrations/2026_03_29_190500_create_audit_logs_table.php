<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('request_id')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->string('source_system', 100)->nullable();
            $table->string('operation_type', 120);
            $table->string('entity_type', 120);
            $table->string('entity_id', 191)->nullable();
            $table->string('provider', 100)->nullable();
            $table->string('status', 60);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['request_id', 'correlation_id'], 'audit_logs_request_correlation_index');
            $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_index');
            $table->index(['source_system', 'operation_type'], 'audit_logs_source_operation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
