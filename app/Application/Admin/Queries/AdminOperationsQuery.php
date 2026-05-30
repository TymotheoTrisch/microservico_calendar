<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class AdminOperationsQuery
{
    public function __construct(
        private readonly SensitiveDataSanitizer $sanitizer,
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    )
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function syncStatus(): array
    {
        if (! $this->hasTable('sync_jobs')) {
            return [
                'pending_jobs' => 0,
                'failed_jobs' => 0,
                'last_job' => null,
                'account_statuses' => [],
                'reprocessable_jobs' => [],
            ];
        }

        $jobs = $this->jobsBaseQuery([]);

        return [
            'pending_jobs' => (clone $jobs)->whereIn('status', ['pending', 'processing', 'queued', 'running'])->count(),
            'failed_jobs' => (clone $jobs)->where('status', 'failed')->count(),
            'last_job' => $this->mapSyncJob((clone $jobs)->where('status', '!=', 'superseded')->orderByDesc('updated_at')->orderByDesc('created_at')->first()),
            'account_statuses' => $this->accounts(['per_page' => 100])['items'],
            'reprocessable_jobs' => (clone $jobs)
                ->where('status', 'failed')
                ->orderByDesc('updated_at')
                ->limit(20)
                ->get()
                ->map(fn (SyncJobModel $job): array => $this->mapSyncJob($job, false))
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function accounts(array $filters): array
    {
        return $this->paginate($this->accountsBaseQuery($filters), $filters, function (CalendarAccountModel $account): array {
            $governance = $this->calendarAccess->accountGovernance($account);
            $panelAccess = $this->calendarAccess->panelAccess($account);

            return [
            'id' => $account->getAttribute('id'),
            'source_system' => $account->getAttribute('source_system'),
            'owner_email' => $account->getAttribute('owner_email'),
            'provider' => $account->getAttribute('provider'),
            'provider_account_id' => $account->getAttribute('provider_account_id'),
            'provider_calendar_id' => $account->getAttribute('provider_calendar_id'),
            'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
            'panel_access_enabled' => (bool) $account->getAttribute('panel_access_enabled'),
            'panel_access_status' => $account->getAttribute('panel_access_status') ?: 'active',
            'panel_access_notes' => $account->getAttribute('panel_access_notes'),
            'last_panel_login_at' => $this->formatDate($account->getAttribute('last_panel_login_at')),
            'entra_object_id' => $account->getAttribute('entra_object_id'),
            'entra_tenant_id' => $account->getAttribute('entra_tenant_id'),
            'calendar_access_profile' => $this->calendarAccess->serializeProfile($this->calendarAccess->profileForAccount($account)),
            'panel_access' => $panelAccess,
            'current_operator_access' => $governance['current_operator_access'],
            'last_synced_at' => $this->formatDate($account->getAttribute('last_synced_at')),
            'last_successful_sync_at' => $this->formatDate($account->getAttribute('last_successful_sync_at') ?? $account->getAttribute('last_synced_at')),
            'last_failed_sync_at' => $this->formatDate($account->getAttribute('last_failed_sync_at')),
            'requires_resync' => (bool) $account->getAttribute('requires_resync'),
            'checkpoint_status' => $account->getAttribute('checkpoint_status') ?? 'unknown',
            'sync_mode' => $account->getAttribute('sync_mode'),
            'last_sync_error_code' => $account->getAttribute('last_sync_error_code'),
            'last_sync_error_message' => $this->sanitizer->sanitizeMessage($account->getAttribute('last_sync_error_message')),
            'checkpoint' => $this->mapAccountCheckpoint((string) $account->getAttribute('id')),
            'team_code' => $account->getAttribute('team_code'),
            'team_name' => $account->getAttribute('team_name'),
            'sector_code' => $account->getAttribute('sector_code'),
            'sector_name' => $account->getAttribute('sector_name'),
            'leader_email' => $account->getAttribute('leader_email'),
            'organization_resolution_status' => $account->getAttribute('organization_resolution_status'),
            'organization_resolution_source' => $account->getAttribute('organization_resolution_source'),
            'organization_resolved_at' => $this->formatDate($account->getAttribute('organization_resolved_at')),
            'created_at' => $this->formatDate($account->getAttribute('created_at')),
            'updated_at' => $this->formatDate($account->getAttribute('updated_at')),
            'deleted_at' => $this->formatDate($account->getAttribute('deleted_at')),
            'latest_job' => $this->mapSyncJob(
                SyncJobModel::query()
                    ->where('calendar_account_id', $account->getAttribute('id'))
                    ->where('status', '!=', 'superseded')
                    ->orderByDesc('updated_at')
                    ->orderByDesc('created_at')
                    ->first(),
                false,
            ),
            'admin_governance' => $governance,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function jobs(array $filters): array
    {
        $query = $this->jobsBaseQuery($filters);

        foreach (['status', 'job_type', 'source_system', 'provider', 'calendar_account_id'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(cast(id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(job_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_message) like ?', ['%'.$search.'%']);
            });
        }

        return $this->paginate($query->orderByDesc('updated_at')->orderByDesc('created_at'), $filters, fn (SyncJobModel $job): array => $this->mapSyncJob($job));
    }

    /**
     * @return array<string, mixed>
     */
    public function jobDetail(string $syncJobId): array
    {
        $job = SyncJobModel::query()->with('account')->find($syncJobId);

        if (! $job instanceof SyncJobModel || ! $this->canReadJob($job)) {
            throw new SyncJobNotFoundException($syncJobId);
        }

        $payload = $job->getAttribute('payload');
        $eventId = $this->eventIdFromPayload($payload);
        $accountId = (string) ($job->getAttribute('calendar_account_id') ?? (is_array($payload) ? ($payload['calendar_account_id'] ?? '') : ''));
        $event = $eventId !== null ? CalendarEventModel::withTrashed()->find($eventId) : null;
        $account = $job->account instanceof CalendarAccountModel
            ? $job->account
            : ($accountId !== '' ? CalendarAccountModel::withTrashed()->find($accountId) : null);
        $errors = $this->integrationErrorsForJob($job, $eventId, $accountId);
        $auditLogs = $this->auditLogsForJob($job, $eventId, $accountId);

        return [
            'job' => $this->mapSyncJob($job),
            'related_event' => $event instanceof CalendarEventModel ? [
                'id' => $event->getAttribute('id'),
                'title' => $event->getAttribute('title'),
                'owner_email' => $event->getAttribute('owner_email'),
                'source_system' => $event->getAttribute('source_system'),
                'status' => $event->getAttribute('status'),
                'starts_at' => $this->formatEventDate($event->getAttribute('starts_at')),
                'ends_at' => $this->formatEventDate($event->getAttribute('ends_at')),
                'deleted_at' => $this->formatDate($event->getAttribute('deleted_at')),
            ] : null,
            'related_account' => $account instanceof CalendarAccountModel ? [
                'id' => $account->getAttribute('id'),
                'owner_email' => $account->getAttribute('owner_email'),
                'source_system' => $account->getAttribute('source_system'),
                'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
                'last_synced_at' => $this->formatDate($account->getAttribute('last_synced_at')),
                'team_code' => $account->getAttribute('team_code'),
                'sector_code' => $account->getAttribute('sector_code'),
            ] : null,
            'integration_errors' => $errors->map(fn (IntegrationErrorModel $error): array => [
                'id' => $error->getAttribute('id'),
                'operation_type' => $error->getAttribute('operation_type'),
                'entity_type' => $error->getAttribute('entity_type'),
                'entity_id' => $error->getAttribute('entity_id'),
                'error_code' => $error->getAttribute('error_code'),
                'error_message' => $this->sanitizer->sanitizeMessage($error->getAttribute('error_message')),
                'retryable' => (bool) $error->getAttribute('retryable'),
                'occurred_at' => $this->formatDate($error->getAttribute('occurred_at')),
                'payload' => $this->sanitizer->maskArray($error->getAttribute('payload')),
            ])->values()->all(),
            'audit_logs' => $auditLogs->map(fn (AuditLogModel $log): array => [
                'id' => $log->getAttribute('id'),
                'operation_type' => $log->getAttribute('operation_type'),
                'entity_type' => $log->getAttribute('entity_type'),
                'entity_id' => $log->getAttribute('entity_id'),
                'status' => $log->getAttribute('status'),
                'error_code' => $log->getAttribute('error_code'),
                'error_message' => $this->sanitizer->sanitizeMessage($log->getAttribute('error_message')),
                'metadata' => $this->sanitizer->maskArray($log->getAttribute('metadata')),
                'created_at' => $this->formatDate($log->getAttribute('created_at')),
            ])->values()->all(),
            'timeline' => $this->jobTimeline($job, $errors, $auditLogs),
            'recommended_action' => $this->jobRecommendedAction($job),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function integrationErrors(array $filters): array
    {
        $query = IntegrationErrorModel::query();
        $this->applyOperationalEntityScope($query);

        foreach (['provider', 'operation_type', 'entity_type', 'entity_id', 'source_system', 'error_code'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (array_key_exists('retryable', $filters)) {
            $query->where('retryable', (bool) $filters['retryable']);
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(cast(id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(operation_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entity_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_message) like ?', ['%'.$search.'%']);
            });
        }

        return $this->paginate($query->orderByDesc('occurred_at')->orderByDesc('created_at'), $filters, fn (IntegrationErrorModel $error): array => [
            'id' => $error->getAttribute('id'),
            'provider' => $error->getAttribute('provider'),
            'operation_type' => $error->getAttribute('operation_type'),
            'entity_type' => $error->getAttribute('entity_type'),
            'entity_id' => $error->getAttribute('entity_id'),
            'source_system' => $error->getAttribute('source_system'),
            'error_code' => $error->getAttribute('error_code'),
            'error_message' => $this->sanitizer->sanitizeMessage($error->getAttribute('error_message')),
            'retryable' => (bool) $error->getAttribute('retryable'),
            'occurred_at' => $this->formatDate($error->getAttribute('occurred_at')),
            'resolved_at' => $this->formatDate($error->getAttribute('resolved_at')),
            'payload' => $this->sanitizer->maskArray($error->getAttribute('payload')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function auditLogs(array $filters): array
    {
        $query = AuditLogModel::query();
        $this->applyOperationalEntityScope($query);

        foreach (['request_id', 'correlation_id', 'source_system', 'operation_type', 'entity_type', 'entity_id', 'provider', 'status'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(cast(id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(cast(request_id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(cast(correlation_id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(operation_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entity_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entity_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_message) like ?', ['%'.$search.'%']);
            });
        }

        return $this->paginate($query->orderByDesc('created_at'), $filters, fn (AuditLogModel $log): array => [
            'id' => $log->getAttribute('id'),
            'request_id' => $log->getAttribute('request_id'),
            'correlation_id' => $log->getAttribute('correlation_id'),
            'source_system' => $log->getAttribute('source_system'),
            'operation_type' => $log->getAttribute('operation_type'),
            'entity_type' => $log->getAttribute('entity_type'),
            'entity_id' => $log->getAttribute('entity_id'),
            'provider' => $log->getAttribute('provider'),
            'status' => $log->getAttribute('status'),
            'duration_ms' => $log->getAttribute('duration_ms'),
            'error_code' => $log->getAttribute('error_code'),
            'error_message' => $this->sanitizer->sanitizeMessage($log->getAttribute('error_message')),
            'metadata' => $this->sanitizer->maskArray($log->getAttribute('metadata')),
            'created_at' => $this->formatDate($log->getAttribute('created_at')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function consumers(array $filters = []): array
    {
        if (! $this->hasTable('api_consumers')) {
            return ['items' => []];
        }

        $query = ApiConsumerModel::with(['scopes', 'operations', 'grants']);

        foreach (['consumer_id', 'source_system'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['status'] ?? '') !== '') {
            $query->where('enabled', $filters['status'] === 'enabled');
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(consumer_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(display_name) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entra_app_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(source_system) like ?', ['%'.$search.'%']);
            });
        }

        return [
            'items' => $query->orderBy('consumer_id')
                ->get()
                ->map(fn (ApiConsumerModel $consumer): array => [
                    'id' => $consumer->getAttribute('id'),
                    'consumer_id' => $consumer->getAttribute('consumer_id'),
                    'display_name' => $consumer->getAttribute('display_name'),
                    'entra_app_id' => $consumer->getAttribute('entra_app_id'),
                    'source_system' => $consumer->getAttribute('source_system'),
                    'enabled' => (bool) $consumer->getAttribute('enabled'),
                    'allow_all_accounts' => (bool) $consumer->getAttribute('allow_all_accounts'),
                    'description' => $consumer->getAttribute('description'),
                    'disabled_at' => $this->formatDate($consumer->getAttribute('disabled_at')),
                    'scopes' => $consumer->scopes->pluck('scope')->values()->all(),
                    'operations' => $consumer->operations->pluck('operation')->values()->all(),
                    'grants' => $consumer->grants
                        ->map(fn ($grant): array => [
                            'grant_type' => $grant->getAttribute('grant_type'),
                            'grant_value' => $grant->getAttribute('grant_value'),
                        ])
                        ->values()
                        ->all(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function organization(array $filters = []): array
    {
        $accounts = $this->accountsBaseQuery([...$filters, 'per_page' => 1000])->get();

        return [
            'teams' => $accounts
                ->filter(fn (CalendarAccountModel $account): bool => filled($account->getAttribute('team_code')))
                ->groupBy(fn (CalendarAccountModel $account): string => (string) $account->getAttribute('team_code'))
                ->map(fn ($group): array => [
                    'team_code' => $group->first()->getAttribute('team_code'),
                    'team_name' => $group->first()->getAttribute('team_name'),
                    'accounts_count' => $group->count(),
                ])
                ->values()
                ->all(),
            'sectors' => $accounts
                ->filter(fn (CalendarAccountModel $account): bool => filled($account->getAttribute('sector_code')))
                ->groupBy(fn (CalendarAccountModel $account): string => (string) $account->getAttribute('sector_code'))
                ->map(fn ($group): array => [
                    'sector_code' => $group->first()->getAttribute('sector_code'),
                    'sector_name' => $group->first()->getAttribute('sector_name'),
                    'accounts_count' => $group->count(),
                ])
                ->values()
                ->all(),
            'resolution' => [
                'resolved' => (clone $this->accountsBaseQuery([]))->where('organization_resolution_status', 'resolved')->count(),
                'pending' => (clone $this->accountsBaseQuery([]))->where('organization_resolution_status', 'pending')->count(),
                'conflict' => (clone $this->accountsBaseQuery([]))->where('organization_resolution_status', 'conflict')->count(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SyncJobModel>
     */
    private function jobsBaseQuery(array $filters): Builder
    {
        $query = SyncJobModel::query();

        if (! $this->calendarAccess->canReadAll()) {
            $accountIds = $this->calendarAccess->readableAccountIds();
            $eventIds = $this->calendarAccess->applyReadableEvents(CalendarEventModel::query())
                ->pluck('id')
                ->map(static fn ($id): string => (string) $id)
                ->all();

            $query->where(function (Builder $scope) use ($accountIds, $eventIds): void {
                if ($accountIds === [] && $eventIds === []) {
                    $scope->whereRaw('1 = 0');

                    return;
                }

                if ($accountIds !== []) {
                    $scope->orWhereIn('calendar_account_id', $accountIds)
                        ->orWhereIn('payload->calendar_account_id', $accountIds);
                }

                if ($eventIds !== []) {
                    $scope->orWhereIn('payload->event_id', $eventIds)
                        ->orWhereIn('payload->calendar_event_id', $eventIds);
                }
            });
        }

        return $query;
    }

    private function applyOperationalEntityScope(Builder $query): void
    {
        if ($this->calendarAccess->canReadAll()) {
            return;
        }

        $accountIds = $this->calendarAccess->readableAccountIds();
        $eventIds = $this->calendarAccess->applyReadableEvents(CalendarEventModel::query())
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
        $table = $query->getModel()->getTable();
        $hasPayload = Schema::hasColumn($table, 'payload');
        $hasMetadata = Schema::hasColumn($table, 'metadata');

        $query->where(function (Builder $scope) use ($accountIds, $eventIds, $hasPayload, $hasMetadata): void {
            if ($accountIds === [] && $eventIds === []) {
                $scope->whereRaw('1 = 0');

                return;
            }

            if ($accountIds !== []) {
                $scope->orWhere(fn (Builder $inner) => $inner->where('entity_type', 'calendar_account')->whereIn('entity_id', $accountIds));

                if ($hasMetadata) {
                    $scope->orWhereIn('metadata->calendar_account_id', $accountIds);
                }

                if ($hasPayload) {
                    $scope->orWhereIn('payload->calendar_account_id', $accountIds);
                }
            }

            if ($eventIds !== []) {
                $scope->orWhere(fn (Builder $inner) => $inner->where('entity_type', 'calendar_event')->whereIn('entity_id', $eventIds));

                if ($hasMetadata) {
                    $scope->orWhereIn('metadata->event_id', $eventIds)
                        ->orWhereIn('metadata->calendar_event_id', $eventIds);
                }

                if ($hasPayload) {
                    $scope->orWhereIn('payload->event_id', $eventIds)
                        ->orWhereIn('payload->calendar_event_id', $eventIds);
                }
            }
        });
    }

    private function canReadJob(SyncJobModel $job): bool
    {
        if ($this->calendarAccess->canReadAll()) {
            return true;
        }

        $payload = $job->getAttribute('payload');
        $eventId = $this->eventIdFromPayload($payload);
        $accountId = (string) ($job->getAttribute('calendar_account_id') ?? (is_array($payload) ? ($payload['calendar_account_id'] ?? '') : ''));

        if ($accountId !== '' && $this->calendarAccess->canReadAccount($accountId)) {
            return true;
        }

        return $eventId !== null && $this->calendarAccess->canReadEvent($eventId);
    }

    /**
     * @return array<string, mixed>
     */
    public function entraConfiguration(): array
    {
        return [
            'tenant_configured' => filled(config('services.microsoft_graph.tenant_id')) || filled(config('services.entra.tenant_id')),
            'jwt_audience_configured' => filled(config('internal_auth.entra.expected_audience')),
            'jwks_cache_seconds' => (int) config('internal_auth.entra.jwks_cache_seconds', 3600),
            'graph_client_configured' => filled(config('services.microsoft_graph.client_id')) && filled(config('services.microsoft_graph.client_secret')),
            'organization_resolution' => [
                'team_prefixes' => (array) config('services.microsoft_graph.organization.team_group_prefixes', []),
                'sector_prefixes' => (array) config('services.microsoft_graph.organization.sector_group_prefixes', []),
                'cache_seconds' => (int) config('services.microsoft_graph.organization.cache_seconds', 3600),
            ],
            'secrets_visible' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CalendarAccountModel>
     */
    private function accountsBaseQuery(array $filters): Builder
    {
        $query = $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query());

        if (($filters['include_deleted'] ?? false) === true) {
            $query->withTrashed();
        }

        foreach (['owner_email', 'source_system', 'provider', 'team_code', 'sector_code', 'organization_resolution_status'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(owner_email) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(provider_account_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(provider_calendar_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(team_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(sector_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(team_name) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(sector_name) like ?', ['%'.$search.'%']);
            });
        }

        return $query->orderBy('owner_email');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @param  callable(TModel): array<string, mixed>  $mapper
     * @return array<string, mixed>
     */
    private function paginate(Builder $query, array $filters, callable $mapper): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();

        return [
            'items' => $query
                ->forPage($page, $perPage)
                ->get()
                ->map($mapper)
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
     * @return array<string, mixed>|null
     */
    private function mapSyncJob(?SyncJobModel $job, bool $includePayload = true): ?array
    {
        if (! $job instanceof SyncJobModel) {
            return null;
        }

        return [
            'id' => $job->getAttribute('id'),
            'job_type' => $job->getAttribute('job_type'),
            'source_system' => $job->getAttribute('source_system'),
            'status' => $job->getAttribute('status'),
            'provider' => $job->getAttribute('provider'),
            'calendar_account_id' => $job->getAttribute('calendar_account_id'),
            'queue' => $job->getAttribute('queue'),
            'attempts' => (int) ($job->getAttribute('attempts') ?? 0),
            'started_at' => $this->formatDate($job->getAttribute('started_at')),
            'finished_at' => $this->formatDate($job->getAttribute('finished_at')),
            'processed_count' => (int) $job->getAttribute('processed_count'),
            'failed_count' => (int) $job->getAttribute('failed_count'),
            'error_code' => $job->getAttribute('error_code'),
            'error_message' => $this->sanitizer->sanitizeMessage($job->getAttribute('error_message')),
            'payload' => $includePayload ? $this->sanitizer->maskArray($job->getAttribute('payload')) : null,
            'created_at' => $this->formatDate($job->getAttribute('created_at')),
            'updated_at' => $this->formatDate($job->getAttribute('updated_at')),
        ];
    }

    private function eventIdFromPayload(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $eventId = $payload['event_id'] ?? $payload['calendar_event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function integrationErrorsForJob(SyncJobModel $job, ?string $eventId, string $accountId): \Illuminate\Support\Collection
    {
        return IntegrationErrorModel::query()
            ->where(function (Builder $query) use ($job, $eventId, $accountId): void {
                $query->where('payload->sync_job_id', $job->getAttribute('id'));

                if ($eventId !== null) {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_event')->where('entity_id', $eventId));
                }

                if ($accountId !== '') {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_account')->where('entity_id', $accountId));
                }
            })
            ->orderByDesc('occurred_at')
            ->limit(20)
            ->get();
    }

    private function auditLogsForJob(SyncJobModel $job, ?string $eventId, string $accountId): \Illuminate\Support\Collection
    {
        return AuditLogModel::query()
            ->where(function (Builder $query) use ($job, $eventId, $accountId): void {
                $query->where('metadata->sync_job_id', $job->getAttribute('id'))
                    ->orWhere('entity_id', $job->getAttribute('id'));

                if ($eventId !== null) {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_event')->where('entity_id', $eventId));
                }

                if ($accountId !== '') {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_account')->where('entity_id', $accountId));
                }
            })
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();
    }

    private function jobTimeline(SyncJobModel $job, \Illuminate\Support\Collection $errors, \Illuminate\Support\Collection $auditLogs): array
    {
        $items = [];

        foreach (['created_at' => 'Job criado', 'started_at' => 'Job em processamento', 'finished_at' => 'Job finalizado'] as $field => $title) {
            $timestamp = $this->formatDate($job->getAttribute($field));

            if ($timestamp !== null) {
                $items[] = [
                    'timestamp' => $timestamp,
                    'type' => $field,
                    'severity' => $job->getAttribute('status') === 'failed' && $field === 'finished_at' ? 'error' : 'info',
                    'title' => $title,
                    'description' => (string) $job->getAttribute('job_type'),
                    'reference_id' => (string) $job->getAttribute('id'),
                    'metadata' => ['status' => $job->getAttribute('status')],
                ];
            }
        }

        foreach ($errors as $error) {
            $items[] = [
                'timestamp' => $this->formatDate($error->getAttribute('occurred_at')) ?? $this->formatDate($error->getAttribute('created_at')),
                'type' => 'integration_error',
                'severity' => 'error',
                'title' => 'Erro de integração',
                'description' => $this->sanitizer->sanitizeMessage($error->getAttribute('error_message')),
                'reference_id' => (string) $error->getAttribute('id'),
                'metadata' => ['error_code' => $error->getAttribute('error_code')],
            ];
        }

        foreach ($auditLogs as $log) {
            $items[] = [
                'timestamp' => $this->formatDate($log->getAttribute('created_at')),
                'type' => 'audit_log',
                'severity' => $log->getAttribute('status') === 'failed' ? 'error' : 'info',
                'title' => (string) $log->getAttribute('operation_type'),
                'description' => (string) $log->getAttribute('status'),
                'reference_id' => (string) $log->getAttribute('id'),
                'metadata' => $this->sanitizer->maskArray($log->getAttribute('metadata')),
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcmp((string) ($b['timestamp'] ?? ''), (string) ($a['timestamp'] ?? '')));

        return $items;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mapAccountCheckpoint(string $calendarAccountId): ?array
    {
        $checkpoint = SyncCheckpointModel::query()
            ->where('calendar_account_id', $calendarAccountId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();

        if (! $checkpoint instanceof SyncCheckpointModel) {
            return null;
        }

        return [
            'provider' => $checkpoint->getAttribute('provider'),
            'checkpoint_key' => $checkpoint->getAttribute('checkpoint_key'),
            'checkpoint_status' => $checkpoint->getAttribute('metadata')['checkpoint_status'] ?? 'valid',
            'has_token' => is_string($checkpoint->getAttribute('checkpoint_token')) && trim((string) $checkpoint->getAttribute('checkpoint_token')) !== '',
            'synced_at' => $this->formatDate($checkpoint->getAttribute('synced_at')),
            'updated_at' => $this->formatDate($checkpoint->getAttribute('updated_at')),
            'metadata' => $this->sanitizer->maskArray($checkpoint->getAttribute('metadata') ?? []),
        ];
    }

    private function jobRecommendedAction(SyncJobModel $job): string
    {
        if ($this->isExpiredDeltaTokenFailure(
            (string) $job->getAttribute('error_code'),
            (string) $job->getAttribute('error_message'),
        )) {
            return 'run_full_sync';
        }

        return match ((string) $job->getAttribute('status')) {
            'failed' => 'reprocess_failed_job',
            'pending', 'processing' => 'wait_for_worker',
            'completed' => 'none',
            default => 'inspect_job',
        };
    }

    private function isExpiredDeltaTokenFailure(?string $errorCode, ?string $errorMessage): bool
    {
        if ($errorCode === 'GRAPH_DELTA_TOKEN_EXPIRED') {
            return true;
        }

        $message = mb_strtolower((string) $errorMessage);

        return $errorCode === 'GRAPH_PERMANENT_ERROR'
            && (str_contains($message, 'syncstatenotfound')
                || str_contains($message, 'sync state generation')
                || str_contains($message, 'deltatoken')
                || str_contains($message, 'delta token'));
    }

    private function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }

    private function formatEventDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format(DateTimeInterface::ATOM) : null;
    }
}
