<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\SyncAccountRecoveryResult;
use App\Application\DTOs\SyncOperationAccepted;
use App\Domain\Shared\Entities\SyncJob;
use App\Jobs\DispatchFullSyncForCalendarAccountJob;
use App\Jobs\DispatchIncrementalSyncForCalendarAccountJob;
use App\Jobs\DispatchRangeSyncForCalendarAccountJob;
use App\Jobs\DispatchReprocessSyncJob;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Integrations\MicrosoftGraph\Clients\GraphRateLimitGuard;
use App\Support\Enums\SyncJobType;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use App\Support\Exceptions\SyncJobNotFoundException;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class SyncAdministrationService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly AuditTrailService $auditTrailService,
        private readonly CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        private readonly GraphRateLimitGuard $graphRateLimitGuard,
        private readonly SyncCheckpointLifecycleService $syncCheckpointLifecycleService,
    ) {
    }

    public function requestFullSync(string $calendarAccountReference, string $sourceSystem): SyncOperationAccepted
    {
        $startedAt = hrtime(true);
        $account = $this->requireAccount($calendarAccountReference, $sourceSystem);
        $this->authorizeAccount($account, 'sync.full');
        $calendarAccountId = $account->id;

        $active = $this->syncJobWriteRepository->findActiveByTypeAndCalendarAccount(
            SyncJobType::SYNC_FULL_ACCOUNT->value,
            $calendarAccountId,
        );

        if ($active !== null) {
            $this->auditTrailService->record(
                sourceSystem: $sourceSystem,
                operationType: 'sync_full_request',
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'accepted',
                provider: 'microsoft_graph',
                durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
                metadata: ['sync_job_id' => $active->id, 'reused' => true],
            );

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
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'sync_full_request',
            entityType: 'calendar_account',
            entityId: $calendarAccountId,
            status: 'pending',
            provider: 'microsoft_graph',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: ['sync_job_id' => $syncJob->id, 'reused' => false],
        );

        return new SyncOperationAccepted($syncJob->id, SyncJobType::SYNC_FULL_ACCOUNT->value, 'pending');
    }

    public function requestIncrementalSync(string $calendarAccountReference, string $sourceSystem): SyncOperationAccepted
    {
        $startedAt = hrtime(true);
        $account = $this->requireAccount($calendarAccountReference, $sourceSystem);
        $this->authorizeAccount($account, 'sync.incremental');
        $calendarAccountId = $account->id;
        $accountState = CalendarAccountModel::query()->find($calendarAccountId);

        if ($accountState instanceof CalendarAccountModel
            && (bool) $accountState->getAttribute('requires_resync')
            && (string) $accountState->getAttribute('checkpoint_status') === 'expired') {
            return $this->requestFullSync($calendarAccountId, $sourceSystem);
        }

        $active = $this->syncJobWriteRepository->findActiveByTypeAndCalendarAccount(
            SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
            $calendarAccountId,
        );

        if ($active !== null) {
            $this->auditTrailService->record(
                sourceSystem: $sourceSystem,
                operationType: 'sync_incremental_request',
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'accepted',
                provider: 'microsoft_graph',
                durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
                metadata: ['sync_job_id' => $active->id, 'reused' => true],
            );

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
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'sync_incremental_request',
            entityType: 'calendar_account',
            entityId: $calendarAccountId,
            status: 'pending',
            provider: 'microsoft_graph',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: ['sync_job_id' => $syncJob->id, 'reused' => false],
        );

        return new SyncOperationAccepted($syncJob->id, SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value, 'pending');
    }

    public function requestRangeSync(
        string $calendarAccountReference,
        string $sourceSystem,
        string $startsAt,
        string $endsAt,
    ): SyncOperationAccepted {
        $startedAt = hrtime(true);
        $account = $this->requireAccount($calendarAccountReference, $sourceSystem);
        $this->authorizeAccount($account, 'sync.range');
        $calendarAccountId = $account->id;

        $active = $this->syncJobWriteRepository->findActiveByTypeAndCalendarAccount(
            SyncJobType::SYNC_RANGE_ACCOUNT->value,
            $calendarAccountId,
        );

        if ($active !== null) {
            $this->auditTrailService->record(
                sourceSystem: $sourceSystem,
                operationType: 'sync_range_request',
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'accepted',
                provider: 'microsoft_graph',
                durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
                metadata: [
                    'sync_job_id' => $active->id,
                    'reused' => true,
                    'range_start' => $startsAt,
                    'range_end' => $endsAt,
                ],
            );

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
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'sync_range_request',
            entityType: 'calendar_account',
            entityId: $calendarAccountId,
            status: 'pending',
            provider: 'microsoft_graph',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'sync_job_id' => $syncJob->id,
                'reused' => false,
                'range_start' => $startsAt,
                'range_end' => $endsAt,
            ],
        );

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

        $account = $this->requireAccount($calendarAccountId, $sourceSystem);
        $this->authorizeAccount($account, 'sync.job.reprocess');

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
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'sync_reprocess_request',
            entityType: 'sync_job',
            entityId: $newSyncJob->id,
            status: 'pending',
            provider: $targetSyncJob->provider ?? 'microsoft_graph',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: ['target_sync_job_id' => $targetSyncJob->id],
        );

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
                && (string) $accountState->getAttribute('checkpoint_status') === 'expired'
                    ? $this->requestFullSync($account->id, $sourceSystem)
                    : $this->requestIncrementalSync($account->id, $sourceSystem);

            if ($accepted->status === 'pending') {
                $queuedCount++;
            }
        }

        return $queuedCount;
    }

    public function recoverAccountSync(
        string $calendarAccountReference,
        string $sourceSystem,
        bool $clearRateLimit = true,
        bool $failActiveJobs = true,
        bool $force = false,
        ?int $minAgeSeconds = null,
    ): SyncAccountRecoveryResult {
        $startedAt = hrtime(true);
        $account = $this->requireAccount($calendarAccountReference, $sourceSystem);
        $this->authorizeAccount($account, 'sync.recover');
        $effectiveMinAgeSeconds = max(0, $minAgeSeconds ?? (int) config('services.sync.stale_job_seconds', 300));
        $rateLimitBucketsCleared = 0;
        $rateLimitIdentifiersCleared = [];

        if ($clearRateLimit) {
            foreach ($this->rateLimitIdentifiers($account->ownerEmail, $account->providerAccountId) as $identifier) {
                $cleared = $this->graphRateLimitGuard->clear($sourceSystem, $identifier);
                $rateLimitBucketsCleared += $cleared;

                if ($cleared > 0) {
                    $rateLimitIdentifiersCleared[] = $identifier;
                }
            }
        }

        $failedSyncJobIds = [];

        if ($failActiveJobs) {
            foreach ($this->activeAccountSyncJobs($account->id) as $syncJob) {
                if (! $force && ! $this->syncJobIsStale($syncJob, $effectiveMinAgeSeconds)) {
                    continue;
                }

                $this->syncJobWriteRepository->markFailed(
                    syncJobId: $syncJob->id,
                    errorCode: 'SYNC_ADMIN_RECOVERY',
                    errorMessage: 'Sync job was marked failed by the sync account recovery endpoint.',
                );
                $failedSyncJobIds[] = $syncJob->id;
            }
        }

        $checkpointCleared = false;
        $checkpointKey = sprintf('calendar_account:%s', $account->id);
        $checkpoint = $this->syncCheckpointLifecycleService->get('microsoft_graph', $checkpointKey);

        if ($checkpoint !== null && ($checkpoint->metadata['checkpoint_status'] ?? null) === 'expired') {
            $this->syncCheckpointLifecycleService->invalidate(
                provider: 'microsoft_graph',
                checkpointKey: $checkpointKey,
                calendarAccountId: $account->id,
                reason: 'SYNC_ADMIN_RECOVERY',
                metadata: array_merge($checkpoint->metadata ?? [], [
                    'recovered_by_admin' => true,
                    'sync_account_recovery_at' => now()->toAtomString(),
                ]),
            );
            $checkpointCleared = true;
        }

        CalendarAccountModel::query()
            ->where('id', $account->id)
            ->update([
                'requires_resync' => $checkpointCleared ? false : DB::raw('requires_resync'),
                'checkpoint_status' => $checkpointCleared ? 'reset' : DB::raw('checkpoint_status'),
                'last_sync_error_code' => $checkpointCleared ? null : DB::raw('last_sync_error_code'),
                'last_sync_error_message' => $checkpointCleared ? null : DB::raw('last_sync_error_message'),
                'updated_at' => now(),
            ]);

        $activeSyncJobIds = array_map(
            static fn (SyncJob $syncJob): string => $syncJob->id,
            $this->activeAccountSyncJobs($account->id),
        );

        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'sync_account_recovery',
            entityType: 'calendar_account',
            entityId: $account->id,
            status: 'completed',
            provider: 'microsoft_graph',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'clear_rate_limit' => $clearRateLimit,
                'fail_active_jobs' => $failActiveJobs,
                'force' => $force,
                'min_age_seconds' => $effectiveMinAgeSeconds,
                'rate_limit_buckets_cleared' => $rateLimitBucketsCleared,
                'failed_sync_job_ids' => $failedSyncJobIds,
                'active_sync_job_ids' => $activeSyncJobIds,
                'expired_checkpoint_reset' => $checkpointCleared,
            ],
        );

        return new SyncAccountRecoveryResult(
            calendarAccountId: $account->id,
            ownerEmail: $account->ownerEmail,
            operation: 'sync_account_recovery',
            force: $force,
            minAgeSeconds: $effectiveMinAgeSeconds,
            rateLimitBucketsCleared: $rateLimitBucketsCleared,
            rateLimitIdentifiersCleared: $rateLimitIdentifiersCleared,
            activeSyncJobsMarkedFailed: count($failedSyncJobIds),
            failedSyncJobIds: $failedSyncJobIds,
            activeSyncJobsRemaining: count($activeSyncJobIds),
            activeSyncJobIds: $activeSyncJobIds,
        );
    }

    /**
     * @return array<int, SyncJob>
     */
    private function activeAccountSyncJobs(string $calendarAccountId): array
    {
        return $this->syncJobWriteRepository->findActiveByTypesAndCalendarAccount(
            [
                SyncJobType::SYNC_FULL_ACCOUNT->value,
                SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
                SyncJobType::SYNC_RANGE_ACCOUNT->value,
            ],
            $calendarAccountId,
        );
    }

    private function syncJobIsStale(SyncJob $syncJob, int $minAgeSeconds): bool
    {
        $referenceAt = $syncJob->status === 'processing'
            ? ($syncJob->startedAt ?? $syncJob->updatedAt)
            : $syncJob->createdAt;

        return $referenceAt->getTimestamp() <= now()->subSeconds($minAgeSeconds)->getTimestamp();
    }

    /**
     * @return array<int, string>
     */
    private function rateLimitIdentifiers(string $ownerEmail, ?string $providerAccountId): array
    {
        return array_values(array_unique(array_filter([
            $providerAccountId,
            $ownerEmail,
        ], static fn (?string $identifier): bool => $identifier !== null && $identifier !== '')));
    }

    private function requireAccount(
        string $calendarAccountReference,
        string $sourceSystem,
    ): \App\Domain\CalendarAccount\Entities\CalendarAccount
    {
        $account = $this->calendarAccountReferenceResolver->resolveReference(
            reference: $calendarAccountReference,
            sourceSystem: $sourceSystem,
            bootstrapByOwnerEmail: true,
            requireExistingUuid: true,
        );

        if ($account !== null) {
            return $account;
        }

        throw new CalendarAccountNotFoundException($calendarAccountReference);
    }

    private function authorizeAccount(
        \App\Domain\CalendarAccount\Entities\CalendarAccount $account,
        string $operation,
    ): void {
        $consumer = request()?->attributes->get('authenticated_consumer');

        if (! $consumer instanceof AuthenticatedConsumer) {
            return;
        }

        app(ConsumerAuthorizationService::class)->assertCanAccessAccount($consumer, $account, $operation);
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
