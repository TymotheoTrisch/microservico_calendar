<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\Exceptions\GraphDeltaTokenExpiredException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphIntegrationException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphRateLimitException;
use App\Integrations\MicrosoftGraph\Mappers\MicrosoftGraphEventMapper;
use App\Support\Enums\SyncJobType;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use App\Support\Exceptions\SyncJobNotFoundException;
use Illuminate\Support\Facades\Cache;

class CalendarAccountGraphSyncExecutionService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly SyncCheckpointLifecycleService $syncCheckpointLifecycleService,
        private readonly GraphEventProviderInterface $graphEventProvider,
        private readonly MicrosoftGraphEventMapper $microsoftGraphEventMapper,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly EntraOrganizationResolverService $entraOrganizationResolverService,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
        private readonly GraphSyncAuditWriter $auditWriter,
        private readonly GraphSyncTelemetryFactory $telemetryFactory,
        private readonly GraphRangeSyncRunner $graphRangeSyncRunner,
        private readonly GraphDeltaSyncRunner $graphDeltaSyncRunner,
    ) {
    }

    public function executeFull(string $calendarAccountId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeSync(
            calendarAccountId: $calendarAccountId,
            syncJobId: $syncJobId,
            sourceSystem: $sourceSystem,
            mode: SyncJobType::SYNC_FULL_ACCOUNT->value,
            forceResetCheckpoint: true,
        );
    }

    public function executeIncremental(string $calendarAccountId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeSync(
            calendarAccountId: $calendarAccountId,
            syncJobId: $syncJobId,
            sourceSystem: $sourceSystem,
            mode: SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
            forceResetCheckpoint: false,
        );
    }

    public function executeRange(
        string $calendarAccountId,
        string $syncJobId,
        string $sourceSystem,
        string $startsAt,
        string $endsAt,
    ): void {
        $mode = SyncJobType::SYNC_RANGE_ACCOUNT->value;
        $lock = Cache::lock(
            sprintf('sync:graph:%s:%s:%s:%s', $mode, $calendarAccountId, md5($startsAt), md5($endsAt)),
            (int) config('services.sync.redis_lock_seconds', 60),
        );

        if (! $lock->get()) {
            return;
        }

        $startedAt = hrtime(true);

        try {
            $syncJob = $this->syncJobWriteRepository->findById($syncJobId);

            if ($syncJob === null) {
                throw new SyncJobNotFoundException($syncJobId);
            }

            if ($syncJob->status === 'completed') {
                return;
            }

            $account = $this->calendarAccountRepository->findById($calendarAccountId);

            if ($account === null) {
                throw new CalendarAccountNotFoundException($calendarAccountId);
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $account = $this->refreshOrganizationSnapshotForSync($account, $sourceSystem, $mode);

            $userId = $account->providerAccountId ?? $account->ownerEmail;

            if (trim($userId) === '') {
                throw new GraphPermanentException(
                    message: "Calendar account {$calendarAccountId} cannot be routed to Graph user.",
                    errorCode: 'GRAPH_ACCOUNT_ROUTING_FAILED',
                    statusCode: 422,
                );
            }

            $top = max(1, (int) config('services.sync.max_events_per_page', 200));
            $progress = new GraphRangeSyncProgress();

            try {
                $this->graphRangeSyncRunner->run(
                    account: $account,
                    sourceSystem: $sourceSystem,
                    userId: $userId,
                    startsAt: $startsAt,
                    endsAt: $endsAt,
                    top: $top,
                    progress: $progress,
                );
            } catch (GraphRateLimitException $exception) {
                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    durationMs: $this->auditWriter->elapsedMs($startedAt),
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->telemetryFactory->rangeMetadata(
                        syncJobId: $syncJobId,
                        startsAt: $startsAt,
                        endsAt: $endsAt,
                        rangeItemCount: $progress->rangeItemCount,
                        hydrationGetCount: $progress->hydrationGetCount,
                    ),
                );

                throw $exception;
            } catch (GraphIntegrationException $exception) {
                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    durationMs: $this->auditWriter->elapsedMs($startedAt),
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->telemetryFactory->rangeMetadata(
                        syncJobId: $syncJobId,
                        startsAt: $startsAt,
                        endsAt: $endsAt,
                        rangeItemCount: $progress->rangeItemCount,
                        hydrationGetCount: $progress->hydrationGetCount,
                    ),
                );

                throw $exception;
            }

            $this->syncJobWriteRepository->markCompleted(
                syncJobId: $syncJobId,
                processedCount: $progress->processedCount,
            );

            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: $mode,
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'completed',
                durationMs: $this->auditWriter->elapsedMs($startedAt),
                metadata: $this->telemetryFactory->rangeMetadata(
                    syncJobId: $syncJobId,
                    startsAt: $startsAt,
                    endsAt: $endsAt,
                    rangeItemCount: $progress->rangeItemCount,
                    hydrationGetCount: $progress->hydrationGetCount,
                    extra: ['processed_count' => $progress->processedCount],
                ),
            );
        } finally {
            $lock->release();
        }
    }

    private function executeSync(
        string $calendarAccountId,
        string $syncJobId,
        string $sourceSystem,
        string $mode,
        bool $forceResetCheckpoint,
    ): void {
        $lock = Cache::lock(
            sprintf('sync:graph:%s:%s', $mode, $calendarAccountId),
            (int) config('services.sync.redis_lock_seconds', 60),
        );

        if (! $lock->get()) {
            return;
        }

        $startedAt = hrtime(true);

        try {
            $syncJob = $this->syncJobWriteRepository->findById($syncJobId);

            if ($syncJob === null) {
                throw new SyncJobNotFoundException($syncJobId);
            }

            if ($syncJob->status === 'completed') {
                return;
            }

            $account = $this->calendarAccountRepository->findById($calendarAccountId);

            if ($account === null) {
                throw new CalendarAccountNotFoundException($calendarAccountId);
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $account = $this->refreshOrganizationSnapshotForSync($account, $sourceSystem, $mode);

            $checkpointKey = sprintf('calendar_account:%s', $calendarAccountId);
            $existingCheckpoint = $forceResetCheckpoint
                ? null
                : $this->syncCheckpointLifecycleService->get('microsoft_graph', $checkpointKey);

            $top = max(1, (int) config('services.sync.max_events_per_page', 200));
            $initialLookbackDays = max(1, (int) config('services.sync.initial_lookback_days', 90));
            $initialLookaheadDays = max(1, (int) config('services.sync.initial_lookahead_days', 180));
            $startDateTime = now()->subDays($initialLookbackDays)->toAtomString();
            $endDateTime = now()->addDays($initialLookaheadDays)->toAtomString();
            $userId = $account->providerAccountId ?? $account->ownerEmail;

            if (trim($userId) === '') {
                throw new GraphPermanentException(
                    message: "Calendar account {$calendarAccountId} cannot be routed to Graph user.",
                    errorCode: 'GRAPH_ACCOUNT_ROUTING_FAILED',
                    statusCode: 422,
                );
            }

            $request = new GraphDeltaEventsRequest(
                userId: $userId,
                calendarId: $account->providerCalendarId,
                sourceSystem: $sourceSystem,
                startDateTime: $existingCheckpoint === null ? $startDateTime : null,
                endDateTime: $existingCheckpoint === null ? $endDateTime : null,
                checkpointToken: $existingCheckpoint?->checkpointToken,
                top: $top,
            );

            $initialWindowApplied = $existingCheckpoint === null;
            $progress = new GraphDeltaSyncProgress(
                latestDeltaToken: $existingCheckpoint?->checkpointToken,
            );

            try {
                $this->graphDeltaSyncRunner->run(
                    account: $account,
                    calendarAccountId: $calendarAccountId,
                    checkpointKey: $checkpointKey,
                    syncJobId: $syncJobId,
                    sourceSystem: $sourceSystem,
                    mode: $mode,
                    userId: $userId,
                    request: $request,
                    top: $top,
                    progress: $progress,
                );
            } catch (GraphDeltaTokenExpiredException $exception) {
                $metadata = $this->telemetryFactory->syncMetadata(
                    syncJobId: $syncJobId,
                    checkpointToken: $existingCheckpoint?->checkpointToken,
                    latestToken: $progress->latestDeltaToken,
                    hasCheckpoint: $existingCheckpoint !== null,
                    initialWindowApplied: $initialWindowApplied,
                    startDateTime: $initialWindowApplied ? $startDateTime : null,
                    endDateTime: $initialWindowApplied ? $endDateTime : null,
                    pageCount: $progress->pageCount,
                    deltaItemCount: $progress->deltaItemCount,
                    hydrationGetCount: $progress->hydrationGetCount,
                    extra: ['mode' => $mode],
                );

                $this->syncCheckpointLifecycleService->invalidate(
                    provider: 'microsoft_graph',
                    checkpointKey: $checkpointKey,
                    calendarAccountId: $calendarAccountId,
                    reason: $exception->errorCode,
                    metadata: $metadata,
                );

                $this->markAccountSyncFailed(
                    calendarAccountId: $calendarAccountId,
                    mode: $mode,
                    checkpointStatus: 'expired',
                    requiresResync: true,
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                );

                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    durationMs: $this->auditWriter->elapsedMs($startedAt),
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: array_merge($metadata, [
                        'checkpoint_invalidated' => true,
                        'requires_resync' => true,
                        'recommended_recovery' => 'sync_full_account',
                    ]),
                );

                throw $exception;
            } catch (GraphRateLimitException $exception) {
                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    durationMs: $this->auditWriter->elapsedMs($startedAt),
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->telemetryFactory->syncMetadata(
                        syncJobId: $syncJobId,
                        checkpointToken: $existingCheckpoint?->checkpointToken,
                        latestToken: $progress->latestDeltaToken,
                        hasCheckpoint: $existingCheckpoint !== null,
                        initialWindowApplied: $initialWindowApplied,
                        startDateTime: $initialWindowApplied ? $startDateTime : null,
                        endDateTime: $initialWindowApplied ? $endDateTime : null,
                        pageCount: $progress->pageCount,
                        deltaItemCount: $progress->deltaItemCount,
                        hydrationGetCount: $progress->hydrationGetCount,
                    ),
                );

                throw $exception;
            } catch (GraphIntegrationException $exception) {
                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    durationMs: $this->auditWriter->elapsedMs($startedAt),
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->telemetryFactory->syncMetadata(
                        syncJobId: $syncJobId,
                        checkpointToken: $existingCheckpoint?->checkpointToken,
                        latestToken: $progress->latestDeltaToken,
                        hasCheckpoint: $existingCheckpoint !== null,
                        initialWindowApplied: $initialWindowApplied,
                        startDateTime: $initialWindowApplied ? $startDateTime : null,
                        endDateTime: $initialWindowApplied ? $endDateTime : null,
                        pageCount: $progress->pageCount,
                        deltaItemCount: $progress->deltaItemCount,
                        hydrationGetCount: $progress->hydrationGetCount,
                    ),
                );

                throw $exception;
            }

            $processedCount = $progress->processedCount;

            $checkpoint = $this->syncCheckpointLifecycleService->advance(
                provider: 'microsoft_graph',
                checkpointKey: $checkpointKey,
                calendarAccountId: $calendarAccountId,
                checkpointToken: $progress->latestDeltaToken,
                metadata: $this->telemetryFactory->syncMetadata(
                    syncJobId: $syncJobId,
                    checkpointToken: $existingCheckpoint?->checkpointToken,
                    latestToken: $progress->latestDeltaToken,
                    hasCheckpoint: $existingCheckpoint !== null,
                    initialWindowApplied: $initialWindowApplied,
                    startDateTime: $initialWindowApplied ? $startDateTime : null,
                    endDateTime: $initialWindowApplied ? $endDateTime : null,
                    pageCount: $progress->pageCount,
                    deltaItemCount: $progress->deltaItemCount,
                    hydrationGetCount: $progress->hydrationGetCount,
                    extra: ['mode' => $mode],
                ),
            );

            $this->syncJobWriteRepository->markCompleted(
                syncJobId: $syncJobId,
                processedCount: $processedCount,
                checkpointToken: $checkpoint->checkpointToken,
            );
            $this->markAccountSyncSucceeded($calendarAccountId, $mode);

            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: $mode,
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'completed',
                durationMs: $this->auditWriter->elapsedMs($startedAt),
                metadata: $this->telemetryFactory->syncMetadata(
                    syncJobId: $syncJobId,
                    checkpointToken: $existingCheckpoint?->checkpointToken,
                    latestToken: $checkpoint->checkpointToken,
                    hasCheckpoint: $existingCheckpoint !== null,
                    initialWindowApplied: $initialWindowApplied,
                    startDateTime: $initialWindowApplied ? $startDateTime : null,
                    endDateTime: $initialWindowApplied ? $endDateTime : null,
                    pageCount: $progress->pageCount,
                    deltaItemCount: $progress->deltaItemCount,
                    hydrationGetCount: $progress->hydrationGetCount,
                    extra: ['processed_count' => $processedCount],
                ),
            );
        } finally {
            $lock->release();
        }
    }

    private function markAccountSyncSucceeded(string $calendarAccountId, string $mode): void
    {
        CalendarAccountModel::query()
            ->where('id', $calendarAccountId)
            ->update([
                'last_synced_at' => now(),
                'last_successful_sync_at' => now(),
                'requires_resync' => false,
                'checkpoint_status' => 'valid',
                'sync_mode' => $mode,
                'last_sync_error_code' => null,
                'last_sync_error_message' => null,
                'updated_at' => now(),
            ]);
    }

    private function markAccountSyncFailed(
        string $calendarAccountId,
        string $mode,
        string $checkpointStatus,
        bool $requiresResync,
        string $errorCode,
        string $errorMessage,
    ): void {
        CalendarAccountModel::query()
            ->where('id', $calendarAccountId)
            ->update([
                'requires_resync' => $requiresResync,
                'checkpoint_status' => $checkpointStatus,
                'sync_mode' => $mode,
                'last_failed_sync_at' => now(),
                'last_sync_error_code' => $errorCode,
                'last_sync_error_message' => $this->sensitiveDataSanitizer->sanitizeMessage($errorMessage),
                'updated_at' => now(),
            ]);
    }

    private function refreshOrganizationSnapshotForSync(
        \App\Domain\CalendarAccount\Entities\CalendarAccount $account,
        string $sourceSystem,
        string $mode,
    ): \App\Domain\CalendarAccount\Entities\CalendarAccount {
        return $this->entraOrganizationResolverService->refreshCalendarAccount(
            account: $account,
            sourceSystem: $sourceSystem,
            operationType: $mode.'_organization_resolution',
        );
    }

    private function withProviderExternalReference(CalendarEvent $event, string $providerEventId): CalendarEvent
    {
        return new CalendarEvent(
            id: $event->id,
            calendarAccountId: $event->calendarAccountId,
            ownerEmail: $event->ownerEmail,
            teamCode: $event->teamCode,
            teamName: $event->teamName,
            sectorCode: $event->sectorCode,
            sectorName: $event->sectorName,
            leaderEmail: $event->leaderEmail,
            organizationResolutionStatus: $event->organizationResolutionStatus,
            authority: $event->authority,
            sourceSystem: $event->sourceSystem,
            title: $event->title,
            description: $event->description,
            startsAt: $event->startsAt,
            endsAt: $event->endsAt,
            timezone: $event->timezone,
            isAllDay: $event->isAllDay,
            status: $event->status,
            idempotencyKey: $event->idempotencyKey,
            externalReference: $providerEventId,
            metadata: $event->metadata,
            location: $event->location,
            attendees: $event->attendees,
            createdAt: $event->createdAt,
            updatedAt: now()->toImmutable(),
            deletedAt: $event->deletedAt,
        );
    }
}
