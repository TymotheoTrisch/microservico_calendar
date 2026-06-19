<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Services\CalendarEventReconciliationService;
use App\Application\Services\AuditTrailService;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Database\Eloquent\Builder;

final class AdminReconciliationQuery
{
    public function __construct(
        private readonly CalendarEventReconciliationService $reconciliation,
        private readonly AuditTrailService $auditTrailService,
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    )
    {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function findings(array $filters): array
    {
        $query = CalendarEventReconciliationFindingModel::query()->with(['event', 'account']);

        $this->applyReadableFindingScope($query);

        foreach (['status', 'severity', 'finding_code', 'recommended_action', 'calendar_account_id', 'calendar_event_id'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['owner_email'] ?? null) !== null && $filters['owner_email'] !== '') {
            $query->whereRaw('lower(owner_email) like ?', ['%'.mb_strtolower((string) $filters['owner_email']).'%']);
        }

        if (($filters['source_system'] ?? null) !== null && $filters['source_system'] !== '') {
            $sourceSystem = (string) $filters['source_system'];
            $query->where(function (Builder $inner) use ($sourceSystem): void {
                $inner->whereHas('event', fn (Builder $event): Builder => $event->where('source_system', $sourceSystem))
                    ->orWhereHas('account', fn (Builder $account): Builder => $account->where('source_system', $sourceSystem));
            });
        }

        if (($filters['search'] ?? null) !== null && $filters['search'] !== '') {
            $search = '%'.mb_strtolower((string) $filters['search']).'%';
            $query->where(function (Builder $inner) use ($search): void {
                $inner->whereRaw('lower(finding_code) like ?', [$search])
                    ->orWhereRaw('lower(recommended_action) like ?', [$search])
                    ->orWhereRaw('lower(owner_email) like ?', [$search])
                    ->orWhereRaw('lower(message) like ?', [$search]);
            });
        }

        if (($filters['only_auto_repairable'] ?? false) === true) {
            $query->where('auto_repairable', true)->where('safe_to_run', true);
        }

        if (($filters['manual_review_only'] ?? false) === true) {
            $query->where(function (Builder $inner): void {
                $inner->where('auto_repairable', false)->orWhere('safe_to_run', false);
            });
        }

        return $this->paginate(
            $query->orderByRaw("case severity when 'critical' then 4 when 'error' then 3 when 'warning' then 2 else 1 end desc")
                ->orderByDesc('detected_at')
                ->orderByDesc('updated_at'),
            $filters,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function finding(string $id): ?array
    {
        $finding = $this->scopedFindingsQuery()->with(['event', 'account'])->find($id);

        if (! $finding instanceof CalendarEventReconciliationFindingModel) {
            return null;
        }

        $eventId = (string) ($finding->getAttribute('calendar_event_id') ?? '');
        $latestJobs = $this->latestJobsByEventId($eventId !== '' ? [$eventId] : []);

        return $this->map($finding, $latestJobs[$eventId] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $activeStatuses = ['open', 'reopened', 'failed_repair', 'running_action'];
        $base = $this->scopedFindingsQuery()->whereIn('status', $activeStatuses);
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
        $recentSummary = $this->scopedFindingsQuery()
            ->selectRaw(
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
            'total_ignored' => $this->scopedFindingsQuery()->where('status', 'ignored')->count(),
            'total_resolved_24h' => $resolved24h,
            'total_reopened_24h' => $reopened24h,
            'top_finding_codes' => $topCodes,
            'top_owner_emails' => $topOwners,
            'top_calendar_accounts' => $topAccounts,
            'stale_findings_count' => (int) ($activeSummary?->getAttribute('stale_findings_count') ?? 0),
            'last_scheduler_run' => $this->formatDate($lastScheduler?->getAttribute('created_at')),
            'last_scheduler_status' => $lastScheduler?->getAttribute('status'),
            'scheduler_enabled' => (bool) config('services.reconciliation.scheduler_enabled', false),
            'scheduler_interval_minutes' => (int) config('services.reconciliation.scheduler_interval_minutes', 15),
            'auto_repair_enabled' => (bool) config('services.reconciliation.auto_repair_enabled', false),
            'auto_repair_policy' => 'safe_actions_only',
            'recommended_focus' => $this->recommendedFocus($critical, $error, $manualReview),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function alerts(array $filters): array
    {
        $query = ReconciliationAlertModel::query();

        foreach (['status', 'severity', 'alert_code'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        return [
            'items' => $query
                ->orderByRaw("case severity when 'critical' then 4 when 'error' then 3 when 'warning' then 2 else 1 end desc")
                ->orderByDesc('created_at')
                ->limit(max(1, min(100, (int) ($filters['per_page'] ?? 25))))
                ->get()
                ->map(fn (ReconciliationAlertModel $alert): array => $this->mapAlert($alert))
                ->values()
                ->all(),
        ];
    }

    private function scopedFindingsQuery(): Builder
    {
        $query = CalendarEventReconciliationFindingModel::query();

        return $this->applyReadableFindingScope($query);
    }

    private function applyReadableFindingScope(Builder $query): Builder
    {
        return $query->where(function (Builder $scope): void {
            $scope->where(fn (Builder $account) => $this->calendarAccess->applyReadableAccountIdScope($account, 'calendar_account_id'))
                ->orWhereHas('event', fn (Builder $event) => $this->calendarAccess->applyReadableEvents($event));
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function acknowledgeAlert(string $id): ?array
    {
        $alert = ReconciliationAlertModel::query()->find($id);

        if (! $alert instanceof ReconciliationAlertModel) {
            return null;
        }

        $alert->forceFill([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
        ])->save();

        $this->auditTrailService->record(
            sourceSystem: 'admin_panel',
            operationType: 'alert_acknowledged',
            entityType: 'reconciliation_alert',
            entityId: (string) $alert->getAttribute('id'),
            status: 'acknowledged',
            provider: 'microsoft_graph',
            metadata: [
                'alert_code' => $alert->getAttribute('alert_code'),
            ],
        );

        return $this->mapAlert($alert->refresh());
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function paginate(Builder $query, array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();
        $findings = $query
            ->forPage($page, $perPage)
            ->get();
        $latestJobs = $this->latestJobsByEventId(
            $findings
                ->pluck('calendar_event_id')
                ->filter()
                ->map(static fn ($id): string => (string) $id)
                ->values()
                ->all(),
        );

        return [
            'items' => $findings
                ->map(fn (CalendarEventReconciliationFindingModel $finding): array => $this->map(
                    $finding,
                    $latestJobs[(string) $finding->getAttribute('calendar_event_id')] ?? null,
                ))
                ->values()
                ->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function map(CalendarEventReconciliationFindingModel $finding, ?SyncJobModel $latestJob = null): array
    {
        $payload = $this->reconciliation->mapFinding($finding);
        $event = $finding->event;
        $account = $finding->account;

        $payload['event'] = $event !== null ? [
            'id' => $event->getAttribute('id'),
            'title' => $event->getAttribute('title'),
            'source_system' => $event->getAttribute('source_system'),
            'status' => $event->getAttribute('status'),
            'starts_at' => optional($event->getAttribute('starts_at'))->toIso8601String(),
            'ends_at' => optional($event->getAttribute('ends_at'))->toIso8601String(),
            'deleted_at' => optional($event->getAttribute('deleted_at'))->toIso8601String(),
        ] : null;
        $payload['account'] = $account !== null ? [
            'id' => $account->getAttribute('id'),
            'owner_email' => $account->getAttribute('owner_email'),
            'source_system' => $account->getAttribute('source_system'),
            'team_code' => $account->getAttribute('team_code'),
            'team_name' => $account->getAttribute('team_name'),
            'sector_code' => $account->getAttribute('sector_code'),
            'sector_name' => $account->getAttribute('sector_name'),
        ] : null;
        $payload['latest_job'] = $latestJob instanceof SyncJobModel ? [
            'id' => $latestJob->getAttribute('id'),
            'job_type' => $latestJob->getAttribute('job_type'),
            'status' => $latestJob->getAttribute('status'),
            'error_code' => $latestJob->getAttribute('error_code'),
            'updated_at' => $this->formatDate($latestJob->getAttribute('updated_at')),
        ] : null;
        $payload['links'] = [
            'event' => $finding->getAttribute('calendar_event_id') ? '/admin/events/'.$finding->getAttribute('calendar_event_id') : null,
            'account' => $finding->getAttribute('calendar_account_id') ? '/admin/graph/accounts?calendar_account_id='.$finding->getAttribute('calendar_account_id') : null,
            'job' => isset($payload['latest_job']['id']) ? '/admin/jobs/'.$payload['latest_job']['id'] : null,
        ];

        return $payload;
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, SyncJobModel>
     */
    private function latestJobsByEventId(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }

        return SyncJobModel::query()
            ->where(function (Builder $query) use ($eventIds): void {
                $query->whereIn('payload->event_id', $eventIds)
                    ->orWhereIn('payload->calendar_event_id', $eventIds);
            })
            ->orderByRaw('coalesce(finished_at, started_at, created_at, updated_at) desc')
            ->orderByDesc('created_at')
            ->get()
            ->unique(function (SyncJobModel $job): string {
                $payload = $job->getAttribute('payload');

                return is_array($payload)
                    ? (string) ($payload['event_id'] ?? $payload['calendar_event_id'] ?? $job->getAttribute('id'))
                    : (string) $job->getAttribute('id');
            })
            ->mapWithKeys(function (SyncJobModel $job): array {
                $payload = $job->getAttribute('payload');
                $eventId = is_array($payload)
                    ? (string) ($payload['event_id'] ?? $payload['calendar_event_id'] ?? '')
                    : '';

                return $eventId !== '' ? [$eventId => $job] : [];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAlert(ReconciliationAlertModel $alert): array
    {
        return [
            'id' => $alert->getAttribute('id'),
            'alert_code' => $alert->getAttribute('alert_code'),
            'severity' => $alert->getAttribute('severity'),
            'message' => $alert->getAttribute('message'),
            'status' => $alert->getAttribute('status'),
            'context' => $alert->getAttribute('context') ?? [],
            'created_at' => $this->formatDate($alert->getAttribute('created_at')),
            'acknowledged_at' => $this->formatDate($alert->getAttribute('acknowledged_at')),
            'resolved_at' => $this->formatDate($alert->getAttribute('resolved_at')),
        ];
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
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
