<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_event_reconciliation_findings', function (Blueprint $table): void {
            $table->timestampTz('ignored_at')->nullable()->after('resolved_at');
            $table->timestampTz('last_seen_at')->nullable()->after('ignored_at');
            $table->timestampTz('action_started_at')->nullable()->after('last_seen_at');
            $table->timestampTz('repair_attempted_at')->nullable()->after('action_started_at');
            $table->timestampTz('repair_finished_at')->nullable()->after('repair_attempted_at');
            $table->text('repair_error')->nullable()->after('repair_finished_at');
            $table->index(['status', 'last_seen_at'], 'reconciliation_status_last_seen_index');
        });

        Schema::create('reconciliation_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('alert_code', 120);
            $table->string('severity', 20);
            $table->text('message');
            $table->string('status', 30)->default('open');
            $table->json('context')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'severity'], 'reconciliation_alert_status_severity_index');
            $table->index(['alert_code', 'status'], 'reconciliation_alert_code_status_index');
            $table->index('created_at', 'reconciliation_alert_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_alerts');

        Schema::table('calendar_event_reconciliation_findings', function (Blueprint $table): void {
            $table->dropIndex('reconciliation_status_last_seen_index');
            $table->dropColumn([
                'ignored_at',
                'last_seen_at',
                'action_started_at',
                'repair_attempted_at',
                'repair_finished_at',
                'repair_error',
            ]);
        });
    }
};
