<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\DTOs\SyncOperationAccepted;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Jobs\DispatchFullSyncForCalendarAccountJob;
use App\Jobs\DispatchIncrementalSyncForCalendarAccountJob;
use App\Jobs\DispatchRangeSyncForCalendarAccountJob;
use App\Jobs\DispatchReprocessSyncJob;
use App\Support\Enums\SyncJobType;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use App\Support\Exceptions\SyncJobNotFoundException;

final class SyncJobRequestService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly SyncAdministrationAccountResolver $accountResolver,
        private readonly SyncRequestAuditWriter $auditWriter,
    ) {
    }

    public function requestFullSync(
        string $calendarAccountReference,
        string $sourceSystem,
        bool $authorize = true,
    ): SyncOperationAccepted
    {
        $startedAt = hrtime(true);
        $account = $this->accountResolver->requireAccount($calendarAccountReference, $sourceSystem);
        if ($authorize) {
            $this->accountResolver->authorizeAccount($account, 'sync.full');
        }
        $calendarAccountId = $account->id;

        $active = $this->syncJobWriteRepository->findActiveByTypeAndCalendarAccount(
            SyncJobType::SYNC_FULL_ACCOUNT->value,
            $calendarAccountId,
        );

        if ($active !== null) {
            $this->auditWriter->record($sourceSystem, 'sync_full_request', 'calendar_account', $calendarAccountId, 'accepted', $startedAt, [
                'sync_job_id' => $active->id,
                'reused' => true,
            ]);

            return new SyncOperationAccepted(
                syncJobId: $active->id,
                operation: SyncJobType::SYNC_FULL_ACCOUNT->value,
                status: $active->status,
            );
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: SyncJobType::SYNC_FULL_ACCOUNT->value,
            sourceSystem: $sourceSystem,
            provider: 'microsoft_graph',
            payload: ['calendar_account_id' => $calendarAccountId],
            calendarAccountId: $calendarAccountId,
        );

        DispatchFullSyncForCalendarAccountJob::dispatch($calendarAccountId, $syncJob->id, $sourceSystem)->onQueue('sync');
        $this->auditWriter->record($sourceSystem, 'sync_full_request', 'calendar_account', $calendarAccountId, 'pending', $startedAt, [
            'sync_job_id' => $syncJob->id,
            'reused' => false,
        ]);

        return new SyncOperationAccepted($syncJob->id, SyncJobType::SYNC_FULL_ACCOUNT->value, 'pending');
    }

    public function requestIncrementalSync(string $calendarAccountReference, string $sourceSystem): SyncOperationAccepted
    {
        $startedAt = hrtime(true);
        $account = $this->accountResolver->requireAccount($calendarAccountReference, $sourceSystem);
        $this->accountResolver->authorizeAccount($account, 'sync.incremental');
        $calendarAccountId = $account->id;
        $accountState = CalendarAccountModel::query()->find($calendarAccountId);

        if ($accountState instanceof CalendarAccountModel
            && (bool) $accountState->getAttribute('requires_resync')
            && in_array((string) $accountState->getAttribute('checkpoint_status'), ['expired', 'reset', 'invalid_account'], true)) {
            return $this->requestFullSync($calendarAccountId, $sourceSystem);
        }

        $active = $this->syncJobWriteRepository->findActiveByTypeAndCalendarAccount(
            SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
            $calendarAccountId,
        );

        if ($active !== null) {
            $this->auditWriter->record($sourceSystem, 'sync_incremental_request', 'calendar_account', $calendarAccountId, 'accepted', $startedAt, [
                'sync_job_id' => $active->id,
                'reused' => true,
            ]);

            return new SyncOperationAccepted(
                syncJobId: $active->id,
                operation: SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
                status: $active->status,
            );
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
            sourceSystem: $sourceSystem,
            provider: 'microsoft_graph',
            payload: ['calendar_account_id' => $calendarAccountId],
            calendarAccountId: $calendarAccountId,
        );

        DispatchIncrementalSyncForCalendarAccountJob::dispatch($calendarAccountId, $syncJob->id, $sourceSystem)->onQueue('sync');
        $this->auditWriter->record($sourceSystem, 'sync_incremental_request', 'calendar_account', $calendarAccountId, 'pending', $startedAt, [
            'sync_job_id' => $syncJob->id,
            'reused' => false,
        ]);

        return new SyncOperationAccepted($syncJob->id, SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value, 'pending');
    }

    public function requestRangeSync(
        string $calendarAccountReference,
        string $sourceSystem,
        string $startsAt,
        string $endsAt,
    ): SyncOperationAccepted {
        $startedAt = hrtime(true);
        $account = $this->accountResolver->requireAccount($calendarAccountReference, $sourceSystem);
        $this->accountResolver->authorizeAccount($account, 'sync.range');
        $calendarAccountId = $account->id;

        $active = $this->syncJobWriteRepository->findActiveByTypeAndCalendarAccount(
            SyncJobType::SYNC_RANGE_ACCOUNT->value,
            $calendarAccountId,
        );

        if ($active !== null) {
            $this->auditWriter->record($sourceSystem, 'sync_range_request', 'calendar_account', $calendarAccountId, 'accepted', $startedAt, [
                'sync_job_id' => $active->id,
                'reused' => true,
                'range_start' => $startsAt,
                'range_end' => $endsAt,
            ]);

            return new SyncOperationAccepted(
                syncJobId: $active->id,
                operation: SyncJobType::SYNC_RANGE_ACCOUNT->value,
                status: $active->status,
            );
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: SyncJobType::SYNC_RANGE_ACCOUNT->value,
            sourceSystem: $sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'calendar_account_id' => $calendarAccountId,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ],
            calendarAccountId: $calendarAccountId,
        );

        DispatchRangeSyncForCalendarAccountJob::dispatch(
            $calendarAccountId,
            $syncJob->id,
            $sourceSystem,
            $startsAt,
            $endsAt,
        )->onQueue('sync');
        $this->auditWriter->record($sourceSystem, 'sync_range_request', 'calendar_account', $calendarAccountId, 'pending', $startedAt, [
            'sync_job_id' => $syncJob->id,
            'reused' => false,
            'range_start' => $startsAt,
            'range_end' => $endsAt,
        ]);

        return new SyncOperationAccepted($syncJob->id, SyncJobType::SYNC_RANGE_ACCOUNT->value, 'pending');
    }

    public function requestReprocess(string $syncJobId, string $sourceSystem): SyncOperationAccepted
    {
        $startedAt = hrtime(true);
        $targetSyncJob = $this->syncJobWriteRepository->findById($syncJobId);

        if ($targetSyncJob === null) {
            throw new SyncJobNotFoundException($syncJobId);
        }

        if ($targetSyncJob->status !== 'failed') {
            throw new \InvalidArgumentException('Only failed sync jobs can be reprocessed.');
        }

        if ($targetSyncJob->jobType === SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value
            && $targetSyncJob->errorCode === 'GRAPH_DELTA_TOKEN_EXPIRED') {
            throw new \InvalidArgumentException('Expired delta checkpoint jobs must be recovered with a full account sync, not reprocessed with the same checkpoint.');
        }

        if (! $this->isReprocessableJobType($targetSyncJob->jobType)) {
            throw new \InvalidArgumentException("Reprocess is not supported for job type {$targetSyncJob->jobType}.");
        }

        $calendarAccountId = $targetSyncJob->calendarAccountId ?? ($targetSyncJob->payload['calendar_account_id'] ?? null);

        if ($calendarAccountId === null) {
            throw new CalendarAccountNotFoundException('unknown');
        }

        $account = $this->accountResolver->requireAccount($calendarAccountId, $sourceSystem);
        $this->accountResolver->authorizeAccount($account, 'sync.job.reprocess');

        $newSyncJob = $this->syncJobWriteRepository->createPending(
            jobType: $targetSyncJob->jobType,
            sourceSystem: $sourceSystem,
            provider: $targetSyncJob->provider ?? 'microsoft_graph',
            payload: $targetSyncJob->payload,
            calendarAccountId: $calendarAccountId,
        );

        DispatchReprocessSyncJob::dispatch(
            targetSyncJobId: $targetSyncJob->id,
            newSyncJobId: $newSyncJob->id,
            sourceSystem: $sourceSystem,
        )->onQueue('sync');
        $this->auditWriter->record($sourceSystem, 'sync_reprocess_request', 'sync_job', $newSyncJob->id, 'pending', $startedAt, [
            'target_sync_job_id' => $targetSyncJob->id,
        ], $targetSyncJob->provider ?? 'microsoft_graph');

        return new SyncOperationAccepted($newSyncJob->id, $targetSyncJob->jobType, 'pending');
    }

    public function requestIncrementalSyncForAll(string $sourceSystem): int
    {
        $accounts = $this->calendarAccountRepository->findSyncEnabled();
        $queuedCount = 0;

        foreach ($accounts as $account) {
            $accountState = CalendarAccountModel::query()->find($account->id);
            $accepted = $accountState instanceof CalendarAccountModel
                && (bool) $accountState->getAttribute('requires_resync')
                && in_array((string) $accountState->getAttribute('checkpoint_status'), ['expired', 'reset', 'invalid_account'], true)
                    ? $this->requestFullSync($account->id, $sourceSystem)
                    : $this->requestIncrementalSync($account->id, $sourceSystem);

            if ($accepted->status === 'pending') {
                $queuedCount++;
            }
        }

        return $queuedCount;
    }

    private function isReprocessableJobType(string $jobType): bool
    {
        return in_array($jobType, [
            SyncJobType::SYNC_FULL_ACCOUNT->value,
            SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
            SyncJobType::SYNC_RANGE_ACCOUNT->value,
            'graph_home_office_create',
            'graph_home_office_update',
            'graph_home_office_delete',
            'graph_blackout_period_create',
            'graph_blackout_period_update',
            'graph_blackout_period_delete',
            'graph_calendar_global_create',
            'graph_calendar_global_update',
            'graph_calendar_global_delete',
            'graph_calendar_global_respond',
            'graph_calendar_global_cancel',
            'graph_calendar_global_forward',
        ], true);
    }
}
