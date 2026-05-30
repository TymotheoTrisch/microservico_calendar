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
        $readableAccountIds = $this->calendarAccess->readableAccountIds();

        $query->where(function (Builder $scope) use ($readableAccountIds): void {
            if ($readableAccountIds !== []) {
                $scope->whereIn('calendar_account_id', $readableAccountIds);
            }

            $scope->orWhereHas('event', fn (Builder $event) => $this->calendarAccess->applyReadableEvents($event));
        });

        foreach (['status', 'severity', 'finding_code', 'recommended_action', 'calendar_account_id', 'calendar_event_id'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['owner_email'] ?? null) !== null && $filters['owner_email'] !== '') {
            $query->whereRaw('lower(owner_email) like ?', ['%'.mb_strtolower((string) $filters['owner_email']).'%']);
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

        return $finding instanceof CalendarEventReconciliationFindingModel ? $this->map($finding) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $activeStatuses = ['open', 'reopened', 'failed_repair', 'running_action'];
        $base = $this->scopedFindingsQuery()->whereIn('status', $activeStatuses);
        $resolved24h = $this->scopedFindingsQuery()
            ->where('status', 'resolved')
            ->where('resolved_at', '>=', now()->subDay())
            ->count();
        $reopened24h = $this->scopedFindingsQuery()
            ->where('status', 'reopened')
            ->where('updated_at', '>=', now()->subDay())
            ->count();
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

        $critical = (clone $base)->where('severity', 'critical')->count();
        $error = (clone $base)->where('severity', 'error')->count();
        $manualReview = (clone $base)->where(function (Builder $query): void {
            $query->where('auto_repairable', false)->orWhere('safe_to_run', false);
        })->count();

        return [
            'total_open' => (clone $base)->count(),
            'total_critical' => $critical,
            'total_error' => $error,
            'total_warning' => (clone $base)->where('severity', 'warning')->count(),
            'total_info' => (clone $base)->where('severity', 'info')->count(),
            'total_auto_repairable' => (clone $base)->where('auto_repairable', true)->where('safe_to_run', true)->count(),
            'total_manual_review' => $manualReview,
            'total_ignored' => $this->scopedFindingsQuery()->where('status', 'ignored')->count(),
            'total_resolved_24h' => $resolved24h,
            'total_reopened_24h' => $reopened24h,
            'top_finding_codes' => $topCodes,
            'top_owner_emails' => $topOwners,
            'top_calendar_accounts' => $topAccounts,
            'stale_findings_count' => (clone $base)
                ->where('status', 'running_action')
                ->where('action_started_at', '<=', now()->subMinutes((int) config('services.reconciliation.stale_processing_minutes', 30)))
                ->count(),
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
        $readableAccountIds = $this->calendarAccess->readableAccountIds();

        return $query->where(function (Builder $scope) use ($readableAccountIds): void {
            if ($readableAccountIds !== []) {
                $scope->whereIn('calendar_account_id', $readableAccountIds);
            }

            $scope->orWhereHas('event', fn (Builder $event) => $this->calendarAccess->applyReadableEvents($event));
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

        return [
            'items' => $query
                ->forPage($page, $perPage)
                ->get()
                ->map(fn (CalendarEventReconciliationFindingModel $finding): array => $this->map($finding))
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
    private function map(CalendarEventReconciliationFindingModel $finding): array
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
        $latestJob = SyncJobModel::query()
            ->where(function (Builder $query) use ($finding): void {
                $eventId = (string) $finding->getAttribute('calendar_event_id');
                $query->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->orderByDesc('updated_at')
            ->first();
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
