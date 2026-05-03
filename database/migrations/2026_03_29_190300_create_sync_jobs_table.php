<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('job_type', 80);
            $table->string('source_system', 100)->nullable();
            $table->string('status', 50);
            $table->string('provider', 100)->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->text('checkpoint_token')->nullable();
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('error_code', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->json('payload')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'job_type'], 'sync_jobs_status_type_index');
            $table->index(['provider', 'created_at'], 'sync_jobs_provider_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_jobs');
    }
};
