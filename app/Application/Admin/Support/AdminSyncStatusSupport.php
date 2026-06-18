<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class AdminSyncStatusSupport
{
    public function __construct(
        private AdminCalendarAccessService $calendarAccess,
        private AdminSchemaInspector $schema,
        private AdminOperationsReadModelMapper $mapper,
    ) {
    }

    public function accountsBaseQuery(array $filters): Builder
    {
        $query = $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query());

        if (($filters['include_deleted'] ?? false) === true) {
            $query->withTrashed();
        }

        foreach (['owner_email', 'provider', 'team_code', 'sector_code', 'organization_resolution_status'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['checkpoint_status'] ?? '') !== '') {
            $query->where('checkpoint_status', $filters['checkpoint_status']);
        }

        if (($filters['status'] ?? '') === 'active') {
            $query->where('sync_enabled', true);
        } elseif (in_array(($filters['status'] ?? ''), ['inactive', 'disabled'], true)) {
            $query->where('sync_enabled', false);
        }

        if (($filters['sync_enabled'] ?? '') === 'enabled') {
            $query->where('sync_enabled', true);
        } elseif (($filters['sync_enabled'] ?? '') === 'disabled') {
            $query->where('sync_enabled', false);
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

    public function syncStatusAccountsBaseQuery(array $filters): Builder
    {
        return $this->applySyncStateFilter(
            $this->accountsBaseQuery($filters),
            (string) ($filters['sync_state'] ?? ''),
        );
    }

    public function applySyncStateFilter(Builder $query, string $state): Builder
    {
        return match ($state) {
            'ok' => $this->applyNoCurrentSyncAttentionCondition($query),
            'attention' => $this->applyCurrentSyncAttentionCondition($query),
            'failed' => $this->applyCurrentSyncFailureCondition($query),
            'resync' => $query->where('requires_resync', true),
            default => $query,
        };
    }

    public function syncStatusAccountsSummary(Builder $query, array $filters): array
    {
        unset($filters);

        $latestJobStatusSql = $this->latestJobStatusSql();
        $currentFailureSql = $this->currentSyncFailureSql();
        $summary = (clone $query)
            ->selectRaw(
                'count(*) as total, '.
                'sum(case when '.$currentFailureSql.' then 1 else 0 end) as failed, '.
                'sum(case when sync_enabled = true and (requires_resync = true or checkpoint_status in (?, ?, ?, ?) or '.$currentFailureSql.') then 1 else 0 end) as attention, '.
                'sum(case when ('.$latestJobStatusSql.") in ('pending', 'processing', 'queued', 'running') then 1 else 0 end) as pending",
                ['expired', 'reset', 'invalid_account', 'failed'],
            )
            ->first();
        $total = (int) ($summary?->getAttribute('total') ?? 0);
        $failed = (int) ($summary?->getAttribute('failed') ?? 0);
        $attention = (int) ($summary?->getAttribute('attention') ?? 0);
        $pending = (int) ($summary?->getAttribute('pending') ?? 0);

        return [
            'total' => $total,
            'healthy' => max(0, $total - $attention),
            'attention' => $attention,
            'failed' => $failed,
            'pending' => $pending,
            'reprocessable' => $failed,
        ];
    }

    public function currentFailedSyncAccountsQuery(): Builder
    {
        return $this->applyCurrentSyncFailureCondition(
            $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query())->where('sync_enabled', true),
        );
    }

    public function applyCurrentSyncFailureCondition(Builder $query): Builder
    {
        return $query->where('sync_enabled', true)
            ->whereRaw($this->currentSyncFailureSql());
    }

    public function applyCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $query->where('sync_enabled', true)
            ->where(function (Builder $query): void {
                $query->whereRaw($this->currentSyncFailureSql())
                    ->orWhere('requires_resync', true)
                    ->orWhereIn('checkpoint_status', ['expired', 'reset', 'invalid_account', 'failed']);
            });
    }

    public function applyNoCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('sync_enabled', false)
                ->orWhere(function (Builder $query): void {
                    $query->where('sync_enabled', true)
                        ->where('requires_resync', false)
                        ->whereNotIn('checkpoint_status', ['expired', 'reset', 'invalid_account', 'failed'])
                        ->whereRaw('not ('.$this->currentSyncFailureSql().')');
                });
        });
    }

    public function applyLatestJobStatusCondition(Builder $query, array $statuses): Builder
    {
        $quotedStatuses = implode(', ', array_map(static fn (string $status): string => DB::getPdo()->quote($status), $statuses));

        return $query->whereRaw('('.$this->latestJobStatusSql().') in ('.$quotedStatuses.')');
    }

    public function latestJobStatusSql(): string
    {
        return <<<'SQL'
select status
from sync_jobs
where sync_jobs.calendar_account_id = calendar_accounts.id
  and sync_jobs.status <> 'superseded'
order by updated_at desc, created_at desc
limit 1
SQL;
    }

    public function currentSyncFailureSql(): string
    {
        return '((('.$this->latestJobStatusSql().") in ('failed', 'permanent_error'))"
            .' or ((('.$this->latestJobStatusSql().') is null) and (last_sync_error_code is not null or last_sync_error_message is not null)))';
    }

    public function currentFailedSyncJobs(array $filters, int $limit): array
    {
        if (! $this->hasTable('sync_jobs')) {
            return [];
        }

        $accountIds = $this->applyCurrentSyncFailureCondition($this->syncStatusAccountsBaseQuery($filters))
            ->limit(max(1, $limit))
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->values()
            ->all();

        return collect($this->latestJobsByAccount($accountIds))
            ->filter(static fn (SyncJobModel $job): bool => in_array((string) $job->getAttribute('status'), ['failed', 'permanent_error'], true))
            ->map(fn (SyncJobModel $job): array => $this->mapper->syncJob($job, false) ?? [])
            ->values()
            ->all();
    }

    public function syncStatusFilterOptions(): array
    {
        $query = $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query());

        return [
            'providers' => $this->distinctValueOptions(clone $query, 'provider'),
            'checkpoints' => $this->distinctValueOptions(clone $query, 'checkpoint_status'),
            'teams' => $this->organizationFilterOptions(clone $query, 'team_code', 'team_name'),
            'sectors' => $this->organizationFilterOptions(clone $query, 'sector_code', 'sector_name'),
        ];
    }

    public function distinctValueOptions(Builder $query, string $column): array
    {
        return $query->reorder()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->map(static fn ($value): array => ['value' => (string) $value, 'label' => (string) $value])
            ->values()
            ->all();
    }

    public function organizationFilterOptions(Builder $query, string $codeColumn, string $nameColumn): array
    {
        return $query->reorder()
            ->whereNotNull($codeColumn)
            ->where($codeColumn, '!=', '')
            ->selectRaw($codeColumn.', max('.$nameColumn.') as label')
            ->groupBy($codeColumn)
            ->orderBy($codeColumn)
            ->get()
            ->map(fn (CalendarAccountModel $account): array => [
                'value' => (string) $account->getAttribute($codeColumn),
                'label' => (string) ($account->getAttribute('label') ?: $account->getAttribute($codeColumn)),
            ])
            ->values()
            ->all();
    }

    public function mapAccountCheckpoint(string $calendarAccountId): ?array
    {
        $checkpoint = SyncCheckpointModel::query()
            ->where('calendar_account_id', $calendarAccountId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();

        return $this->mapper->checkpoint($checkpoint);
    }

    public function accountsForIntegrationErrors(Collection $errors): array
    {
        $accountIdsByErrorId = [];
        $directAccountIds = $errors
            ->filter(static fn (IntegrationErrorModel $error): bool => (string) $error->getAttribute('entity_type') === 'calendar_account')
            ->mapWithKeys(static fn (IntegrationErrorModel $error): array => [(string) $error->getAttribute('id') => (string) $error->getAttribute('entity_id')])
            ->filter()
            ->all();
        $eventIdsByErrorId = $errors
            ->filter(static fn (IntegrationErrorModel $error): bool => (string) $error->getAttribute('entity_type') === 'calendar_event')
            ->mapWithKeys(static fn (IntegrationErrorModel $error): array => [(string) $error->getAttribute('id') => (string) $error->getAttribute('entity_id')])
            ->filter()
            ->all();

        $eventAccountIds = [];
        if ($eventIdsByErrorId !== []) {
            $events = CalendarEventModel::withTrashed()
                ->select(['id', 'calendar_account_id'])
                ->whereIn('id', array_values($eventIdsByErrorId))
                ->get()
                ->keyBy(fn (CalendarEventModel $event): string => (string) $event->getAttribute('id'));

            foreach ($eventIdsByErrorId as $errorId => $eventId) {
                $event = $events->get($eventId);
                $accountId = $event instanceof CalendarEventModel ? $event->getAttribute('calendar_account_id') : null;
                if ($accountId !== null && $accountId !== '') {
                    $eventAccountIds[$errorId] = (string) $accountId;
                }
            }
        }

        foreach ($directAccountIds + $eventAccountIds as $errorId => $accountId) {
            $accountIdsByErrorId[$errorId] = $accountId;
        }

        if ($accountIdsByErrorId === []) {
            return [];
        }

        $accountsById = CalendarAccountModel::withTrashed()
            ->select(['id', 'owner_email', 'display_name'])
            ->whereIn('id', array_values(array_unique($accountIdsByErrorId)))
            ->get()
            ->keyBy(fn (CalendarAccountModel $account): string => (string) $account->getAttribute('id'))
            ->all();
        $accountsByErrorId = [];

        foreach ($accountIdsByErrorId as $errorId => $accountId) {
            if (array_key_exists($accountId, $accountsById)) {
                $accountsByErrorId[$errorId] = $accountsById[$accountId];
            }
        }

        return $accountsByErrorId;
    }

    public function syncJobListColumns(): array
    {
        return [
            'id',
            'job_type',
            'source_system',
            'status',
            'provider',
            'calendar_account_id',
            'started_at',
            'finished_at',
            'processed_count',
            'failed_count',
            'error_code',
            'error_message',
            'payload',
            'created_at',
            'updated_at',
        ];
    }

    public function latestJobsByAccount(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        $jobs = [];
        if (DB::connection()->getDriverName() === 'pgsql') {
            $placeholders = implode(',', array_fill(0, count($accountIds), '(?::uuid)'));
            $rows = SyncJobModel::hydrate(
                collect(DB::select(
                    <<<SQL
                    select job.id,
                           job.job_type,
                           job.source_system,
                           job.status,
                           job.provider,
                           job.calendar_account_id,
                           job.started_at,
                           job.finished_at,
                           job.processed_count,
                           job.failed_count,
                           job.error_code,
                           job.error_message,
                           job.created_at,
                           job.updated_at
                    from (values {$placeholders}) as account_ids(calendar_account_id)
                    join lateral (
                        select id,
                               job_type,
                               source_system,
                               status,
                               provider,
                               calendar_account_id,
                               started_at,
                               finished_at,
                               processed_count,
                               failed_count,
                               error_code,
                               error_message,
                               created_at,
                               updated_at
                        from sync_jobs
                        where sync_jobs.calendar_account_id = account_ids.calendar_account_id
                          and sync_jobs.status <> 'superseded'
                        order by updated_at desc, created_at desc
                        limit 1
                    ) job on true
                    SQL,
                    $accountIds,
                ))
                    ->map(static fn (object $row): array => (array) $row)
                    ->all(),
            );
        } else {
            $rows = SyncJobModel::query()
                ->select($this->syncJobListColumns())
                ->whereIn('calendar_account_id', $accountIds)
                ->where('status', '!=', 'superseded')
                ->orderBy('calendar_account_id')
                ->orderByDesc('updated_at')
                ->orderByDesc('created_at')
                ->get();
        }

        foreach ($rows as $job) {
            $accountId = (string) $job->getAttribute('calendar_account_id');

            if ($accountId !== '' && ! array_key_exists($accountId, $jobs)) {
                $jobs[$accountId] = $job;
            }
        }

        return $jobs;
    }

    public function latestCheckpointsByAccount(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        $checkpoints = [];
        if (DB::connection()->getDriverName() === 'pgsql') {
            $placeholders = implode(',', array_fill(0, count($accountIds), '(?::uuid)'));
            $rows = SyncCheckpointModel::hydrate(
                collect(DB::select(
                    <<<SQL
                    select checkpoint.id,
                           checkpoint.calendar_account_id,
                           checkpoint.provider,
                           checkpoint.checkpoint_key,
                           checkpoint.checkpoint_token,
                           checkpoint.metadata,
                           checkpoint.synced_at,
                           checkpoint.updated_at
                    from (values {$placeholders}) as account_ids(calendar_account_id)
                    join lateral (
                        select id,
                               calendar_account_id,
                               provider,
                               checkpoint_key,
                               checkpoint_token,
                               metadata,
                               synced_at,
                               updated_at
                        from sync_checkpoints
                        where sync_checkpoints.calendar_account_id = account_ids.calendar_account_id
                          and sync_checkpoints.provider = 'microsoft_graph'
                        order by updated_at desc
                        limit 1
                    ) checkpoint on true
                    SQL,
                    $accountIds,
                ))
                    ->map(static fn (object $row): array => (array) $row)
                    ->all(),
            );
        } else {
            $rows = SyncCheckpointModel::query()
                ->select([
                    'id',
                    'calendar_account_id',
                    'provider',
                    'checkpoint_key',
                    'checkpoint_token',
                    'metadata',
                    'synced_at',
                    'updated_at',
                ])
                ->whereIn('calendar_account_id', $accountIds)
                ->where('provider', 'microsoft_graph')
                ->orderBy('calendar_account_id')
                ->orderByDesc('updated_at')
                ->get();
        }

        foreach ($rows as $checkpoint) {
            $accountId = (string) $checkpoint->getAttribute('calendar_account_id');

            if ($accountId !== '' && ! array_key_exists($accountId, $checkpoints)) {
                $checkpoints[$accountId] = $checkpoint;
            }
        }

        return $checkpoints;
    }

    private function hasTable(string $table): bool
    {
        try {
            return $this->schema->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
