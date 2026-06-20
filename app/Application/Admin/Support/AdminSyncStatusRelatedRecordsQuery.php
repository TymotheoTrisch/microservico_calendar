<?php

namespace App\Application\Admin\Support;

use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class AdminSyncStatusRelatedRecordsQuery
{
    public function __construct(
        private AdminOperationsReadModelMapper $mapper,
    ) {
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

    /**
     * @param  Collection<int, IntegrationErrorModel>  $errors
     * @return array<string, CalendarAccountModel>
     */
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

    /**
     * @return array<int, string>
     */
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

    /**
     * @param  array<int, string>  $accountIds
     * @return array<string, SyncJobModel>
     */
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

    /**
     * @param  array<int, string>  $accountIds
     * @return array<string, SyncCheckpointModel>
     */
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
}
