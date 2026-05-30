<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Support\Facades\Schema;

final class AdminDashboardQuery
{
    public function __construct(private readonly OperationalDateTimeFormatter $dateTimeFormatter)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $events = $this->hasTable('calendar_events') ? CalendarEventModel::query()->count() : 0;
        $accounts = $this->hasTable('calendar_accounts') ? CalendarAccountModel::query()->count() : 0;
        $pendingJobs = $this->hasTable('sync_jobs') ? SyncJobModel::query()->whereIn('status', ['pending', 'queued', 'running'])->count() : 0;
        $failedJobs = $this->hasTable('sync_jobs') ? SyncJobModel::query()->whereIn('status', ['failed', 'permanent_error'])->count() : 0;
        $lastSync = $this->hasTable('sync_jobs')
            ? SyncJobModel::query()->whereNotNull('finished_at')->max('finished_at')
            : null;
        $openReconciliation = $this->hasTable('calendar_event_reconciliation_findings')
            ? CalendarEventReconciliationFindingModel::query()->whereIn('status', ['open', 'reopened', 'failed_repair', 'running_action'])->count()
            : 0;
        $criticalReconciliation = $this->hasTable('calendar_event_reconciliation_findings')
            ? CalendarEventReconciliationFindingModel::query()->whereIn('status', ['open', 'reopened', 'failed_repair', 'running_action'])->where('severity', 'critical')->count()
            : 0;
        $openAlerts = $this->hasTable('reconciliation_alerts')
            ? ReconciliationAlertModel::query()->where('status', 'open')->count()
            : 0;

        $statusReasons = [];

        if ($failedJobs > 0) {
            $statusReasons[] = [
                'code' => 'failed_jobs',
                'message' => sprintf('%d job(s) com erro exigem análise operacional.', $failedJobs),
            ];
        }

        if ($criticalReconciliation > 0) {
            $statusReasons[] = [
                'code' => 'critical_reconciliation_findings',
                'message' => sprintf('%d finding(s) crítico(s) de reconciliação estão abertos.', $criticalReconciliation),
            ];
        }

        if ($openAlerts > 0) {
            $statusReasons[] = [
                'code' => 'open_reconciliation_alerts',
                'message' => sprintf('%d alerta(s) de reconciliação estão abertos.', $openAlerts),
            ];
        }

        return [
            'status' => $statusReasons !== [] ? 'attention' : 'operational',
            'status_reasons' => $statusReasons,
            'metrics' => [
                'events_monitored' => $events,
                'jobs_pending' => $pendingJobs,
                'jobs_failed' => $failedJobs,
                'graph_accounts' => $accounts,
                'last_sync_at' => $this->dateTimeFormatter->format($lastSync),
            ],
            'reconciliation' => [
                'total_open' => $openReconciliation,
                'total_critical' => $criticalReconciliation,
                'open_alerts' => $openAlerts,
                'scheduler_enabled' => (bool) config('services.reconciliation.scheduler_enabled', false),
                'scheduler_interval_minutes' => (int) config('services.reconciliation.scheduler_interval_minutes', 15),
                'auto_repair_enabled' => (bool) config('services.reconciliation.auto_repair_enabled', false),
                'auto_repair_policy' => 'safe_actions_only',
            ],
        ];
    }

    private function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
