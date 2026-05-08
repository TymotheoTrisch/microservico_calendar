<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_event_reconciliation_findings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('calendar_event_id')->constrained('calendar_events')->cascadeOnDelete();
            $table->foreignUuid('calendar_account_id')->nullable()->constrained('calendar_accounts')->nullOnDelete();
            $table->string('owner_email')->nullable();
            $table->string('finding_code', 120);
            $table->string('severity', 20);
            $table->string('recommended_action', 120)->nullable();
            $table->boolean('auto_repairable')->default(false);
            $table->boolean('safe_to_run')->default(false);
            $table->string('status', 30)->default('open');
            $table->json('evidence')->nullable();
            $table->timestampTz('detected_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'severity'], 'reconciliation_status_severity_index');
            $table->index(['calendar_event_id', 'status'], 'reconciliation_event_status_index');
            $table->index(['calendar_account_id', 'status'], 'reconciliation_account_status_index');
            $table->index(['finding_code', 'status'], 'reconciliation_code_status_index');
            $table->index(['owner_email', 'status'], 'reconciliation_owner_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_event_reconciliation_findings');
    }
};
