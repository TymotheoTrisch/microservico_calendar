<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\AuditLogModel;

final readonly class AdminReconciliationSummaryQuery
{
    public function __construct(
        private AdminReconciliationFindingScope $scope,
        private AdminReconciliationReadModelMapper $mapper,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $activeStatuses = ['open', 'reopened', 'failed_repair', 'running_action'];
        $base = $this->scope->query()->whereIn('status', $activeStatuses);
        $staleThreshold = now()->subMinutes((int) config('services.reconciliation.stale_processing_minutes', 30));
        $activeSummary = (clone $base)
            ->selectRaw(
                'count(*) as total_open, '.
                "sum(case when severity = 'critical' then 1 else 0 end) as total_critical, ".
                "sum(case when severity = 'error' then 1 else 0 end) as total_error, ".
                "sum(case when severity = 'warning' then 1 else 0 end) as total_warning, ".
                "sum(case when severity = 'info' then 1 else 0 end) as total_info, ".
                'sum(case when auto_repairable = ? and safe_to_run = ? then 1 else 0 end) as total_auto_repairable, '.
                'sum(case when auto_repairable = ? or safe_to_run = ? then 1 else 0 end) as total_manual_review, '.
                "sum(case when status = 'running_action' and action_started_at <= ? then 1 else 0 end) as stale_findings_count",
                [true, true, false, false, $staleThreshold],
            )
            ->first();
        $last24h = now()->subDay();
        $recentSummary = $this->scope->query()
            ->selectRaw(
                "sum(case when status = 'ignored' then 1 else 0 end) as total_ignored, ".
                "sum(case when status = 'resolved' and resolved_at >= ? then 1 else 0 end) as resolved_24h, ".
                "sum(case when status = 'reopened' and updated_at >= ? then 1 else 0 end) as reopened_24h",
                [$last24h, $last24h],
            )
            ->first();
        $resolved24h = (int) ($recentSummary?->getAttribute('resolved_24h') ?? 0);
        $reopened24h = (int) ($recentSummary?->getAttribute('reopened_24h') ?? 0);
        $lastScheduler = AuditLogModel::query()
            ->where('entity_type', 'calendar_event_reconciliation_scheduler')
            ->whereIn('operation_type', ['scheduler_finished', 'scheduler_failed'])
            ->orderByDesc('created_at')
            ->first();

        $topCodes = (clone $base)
            ->selectRaw('finding_code, count(*) as total')
            ->groupBy('finding_code')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => ['finding_code' => $row->finding_code, 'total' => (int) $row->total])
            ->values()
            ->all();

        $topOwners = (clone $base)
            ->whereNotNull('owner_email')
            ->selectRaw('owner_email, count(*) as total')
            ->groupBy('owner_email')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => ['owner_email' => $row->owner_email, 'total' => (int) $row->total])
            ->values()
            ->all();

        $topAccounts = (clone $base)
            ->whereNotNull('calendar_account_id')
            ->selectRaw('calendar_account_id, count(*) as total')
            ->groupBy('calendar_account_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => ['calendar_account_id' => $row->calendar_account_id, 'total' => (int) $row->total])
            ->values()
            ->all();

        $critical = (int) ($activeSummary?->getAttribute('total_critical') ?? 0);
        $error = (int) ($activeSummary?->getAttribute('total_error') ?? 0);
        $manualReview = (int) ($activeSummary?->getAttribute('total_manual_review') ?? 0);

        return [
            'total_open' => (int) ($activeSummary?->getAttribute('total_open') ?? 0),
            'total_critical' => $critical,
            'total_error' => $error,
            'total_warning' => (int) ($activeSummary?->getAttribute('total_warning') ?? 0),
            'total_info' => (int) ($activeSummary?->getAttribute('total_info') ?? 0),
            'total_auto_repairable' => (int) ($activeSummary?->getAttribute('total_auto_repairable') ?? 0),
            'total_manual_review' => $manualReview,
            'total_ignored' => (int) ($recentSummary?->getAttribute('total_ignored') ?? 0),
            'total_resolved_24h' => $resolved24h,
            'total_reopened_24h' => $reopened24h,
            'top_finding_codes' => $topCodes,
            'top_owner_emails' => $topOwners,
            'top_calendar_accounts' => $topAccounts,
            'stale_findings_count' => (int) ($activeSummary?->getAttribute('stale_findings_count') ?? 0),
            'last_scheduler_run' => $this->mapper->date($lastScheduler?->getAttribute('created_at')),
            'last_scheduler_status' => $lastScheduler?->getAttribute('status'),
            'scheduler_enabled' => (bool) config('services.reconciliation.scheduler_enabled', false),
            'scheduler_interval_minutes' => (int) config('services.reconciliation.scheduler_interval_minutes', 15),
            'auto_repair_enabled' => (bool) config('services.reconciliation.auto_repair_enabled', false),
            'auto_repair_policy' => 'safe_actions_only',
            'recommended_focus' => $this->recommendedFocus($critical, $error, $manualReview),
        ];
    }

    private function recommendedFocus(int $critical, int $error, int $manualReview): string
    {
        if ($critical > 0) {
            return 'Priorize findings criticos e eventos soft-deletados com link Graph ativo.';
        }

        if ($error > 0) {
            return 'Priorize erros de publicacao e jobs Graph falhos.';
        }

        if ($manualReview > 0) {
            return 'Revise findings manuais antes de habilitar qualquer automacao adicional.';
        }

        return 'Manter monitoramento e acompanhar novos alertas.';
    }
}
