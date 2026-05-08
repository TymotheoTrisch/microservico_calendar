<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Support\Facades\Schema;

final class AdminDashboardQuery
{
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

        return [
            'status' => $failedJobs > 0 || $criticalReconciliation > 0 || $openAlerts > 0 ? 'attention' : 'operational',
            'metrics' => [
                'events_monitored' => $events,
                'jobs_pending' => $pendingJobs,
                'jobs_failed' => $failedJobs,
                'graph_accounts' => $accounts,
                'last_sync_at' => $lastSync,
            ],
            'reconciliation' => [
                'total_open' => $openReconciliation,
                'total_critical' => $criticalReconciliation,
                'open_alerts' => $openAlerts,
                'scheduler_enabled' => (bool) config('services.reconciliation.scheduler_enabled', false),
                'auto_repair_enabled' => (bool) config('services.reconciliation.auto_repair_enabled', false),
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
