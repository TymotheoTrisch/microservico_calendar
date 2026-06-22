<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AdminDashboardQuery
{
    public function __construct(
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
        private readonly AdminSchemaInspector $schema,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $cacheSeconds = max(0, (int) config('admin.dashboard.cache_seconds', 10));

        if ($cacheSeconds === 0) {
            return $this->buildSummary();
        }

        return Cache::remember('admin:dashboard:summary', $cacheSeconds, fn (): array => $this->buildSummary());
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSummary(): array
    {
        $events = $this->hasTable('calendar_events') ? CalendarEventModel::query()->count() : 0;
        $accounts = $this->hasTable('calendar_accounts') ? CalendarAccountModel::query()->count() : 0;
        $pendingJobs = $this->hasTable('sync_jobs') ? SyncJobModel::query()->whereIn('status', ['pending', 'queued', 'running'])->count() : 0;
        $failedJobs = $this->currentFailedJobsCount();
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
            return $this->schema->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    private function currentFailedJobsCount(): int
    {
        if (! $this->hasTable('sync_jobs')) {
            return 0;
        }

        $latestAccountJobs = DB::query()->fromSub(
            DB::table('sync_jobs')
                ->join('calendar_accounts', 'calendar_accounts.id', '=', 'sync_jobs.calendar_account_id')
                ->select(['sync_jobs.calendar_account_id', 'sync_jobs.status'])
                ->selectRaw('row_number() over (partition by sync_jobs.calendar_account_id order by sync_jobs.updated_at desc, sync_jobs.created_at desc) as row_number')
                ->where('calendar_accounts.sync_enabled', true)
                ->whereNotNull('sync_jobs.calendar_account_id')
                ->where('sync_jobs.status', '!=', 'superseded'),
            'latest_account_jobs',
        );

        $currentAccountFailures = (clone $latestAccountJobs)
            ->where('row_number', 1)
            ->whereIn('status', ['failed', 'permanent_error'])
            ->count();

        return $currentAccountFailures;
    }
}
