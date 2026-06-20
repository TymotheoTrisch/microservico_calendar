<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Domain\CalendarEvent\Policies\EventAuthorityPolicy;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphCalendarClient;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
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
        private readonly EventAuthorityPolicy $eventAuthorityPolicy,
        private readonly GraphEventCategoryService $graphEventCategoryService,
        private readonly MicrosoftGraphEventMapper $microsoftGraphEventMapper,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly EntraOrganizationResolverService $entraOrganizationResolverService,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
        private readonly GraphSyncAuditWriter $auditWriter,
        private readonly GraphSyncTelemetryFactory $telemetryFactory,
        private readonly GraphEventImportMapper $eventImportMapper,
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
            $processedCount = 0;
            $hydrationGetCount = 0;
            $rangeItemCount = 0;

            try {
                $graphEvents = $this->graphEventProvider->listEventsByRange(new GraphListEventsRequest(
                    userId: $userId,
                    calendarId: $account->providerCalendarId,
                    startDateTime: $startsAt,
                    endDateTime: $endsAt,
                    sourceSystem: $sourceSystem,
                    top: $top,
                ));

                $rangeItemCount = count($graphEvents);

                foreach ($graphEvents as $graphEvent) {
                    if (MicrosoftGraphCalendarClient::requiresDeltaHydration($graphEvent)) {
                        $graphEvent = $this->graphEventProvider->getEvent(new GraphGetEventRequest(
                            userId: $userId,
                            calendarId: $account->providerCalendarId,
                            providerEventId: $graphEvent->providerEventId,
                            sourceSystem: $sourceSystem,
                        ));
                        $hydrationGetCount++;
                    }

                    $processedCount += $this->applyGraphEvent($account, $sourceSystem, $graphEvent);
                }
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
                        rangeItemCount: $rangeItemCount,
                        hydrationGetCount: $hydrationGetCount,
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
                        rangeItemCount: $rangeItemCount,
                        hydrationGetCount: $hydrationGetCount,
                    ),
                );

                throw $exception;
            }

            $this->syncJobWriteRepository->markCompleted(
                syncJobId: $syncJobId,
                processedCount: $processedCount,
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
                    rangeItemCount: $rangeItemCount,
                    hydrationGetCount: $hydrationGetCount,
                    extra: ['processed_count' => $processedCount],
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

            $processedCount = 0;
            $deltaItemCount = 0;
            $hydrationGetCount = 0;
            $pageCount = 0;
            $initialWindowApplied = $existingCheckpoint === null;
            $latestDeltaToken = $existingCheckpoint?->checkpointToken;

            try {
                do {
                    $deltaResponse = $this->graphEventProvider->listDeltaEvents($request);
                    $pageCount += max(1, $deltaResponse->pageCount);
                    $deltaItemCount += $deltaResponse->rawItemCount > 0 ? $deltaResponse->rawItemCount : count($deltaResponse->items);
                    $hydrationGetCount += $deltaResponse->hydrationGetCount;

                    foreach ($deltaResponse->items as $graphEvent) {
                        $processedCount += $this->applyGraphEvent($account, $sourceSystem, $graphEvent);
                    }

                    if ($deltaResponse->deltaToken !== null && $deltaResponse->deltaToken !== '') {
                        $latestDeltaToken = $deltaResponse->deltaToken;
                    }

                    if ($deltaResponse->nextToken === null || $deltaResponse->nextToken === '') {
                        break;
                    }

                    $latestDeltaToken = $deltaResponse->nextToken;
                    $this->syncCheckpointLifecycleService->advance(
                        provider: 'microsoft_graph',
                        checkpointKey: $checkpointKey,
                        calendarAccountId: $calendarAccountId,
                        checkpointToken: $latestDeltaToken,
                        metadata: [
                            'mode' => $mode,
                            'sync_job_id' => $syncJobId,
                            'partial' => true,
                            'pages_processed' => $pageCount,
                            'delta_items_seen' => $deltaItemCount,
                            'hydration_gets' => $hydrationGetCount,
                        ],
                    );

                    $request = new GraphDeltaEventsRequest(
                        userId: $userId,
                        calendarId: $account->providerCalendarId,
                        sourceSystem: $sourceSystem,
                        checkpointToken: $deltaResponse->nextToken,
                        top: $top,
                    );
                } while (true);
            } catch (GraphDeltaTokenExpiredException $exception) {
                $metadata = $this->telemetryFactory->syncMetadata(
                    syncJobId: $syncJobId,
                    checkpointToken: $existingCheckpoint?->checkpointToken,
                    latestToken: $latestDeltaToken,
                    hasCheckpoint: $existingCheckpoint !== null,
                    initialWindowApplied: $initialWindowApplied,
                    startDateTime: $initialWindowApplied ? $startDateTime : null,
                    endDateTime: $initialWindowApplied ? $endDateTime : null,
                    pageCount: $pageCount,
                    deltaItemCount: $deltaItemCount,
                    hydrationGetCount: $hydrationGetCount,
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
                        latestToken: $latestDeltaToken,
                        hasCheckpoint: $existingCheckpoint !== null,
                        initialWindowApplied: $initialWindowApplied,
                        startDateTime: $initialWindowApplied ? $startDateTime : null,
                        endDateTime: $initialWindowApplied ? $endDateTime : null,
                        pageCount: $pageCount,
                        deltaItemCount: $deltaItemCount,
                        hydrationGetCount: $hydrationGetCount,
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
                        latestToken: $latestDeltaToken,
                        hasCheckpoint: $existingCheckpoint !== null,
                        initialWindowApplied: $initialWindowApplied,
                        startDateTime: $initialWindowApplied ? $startDateTime : null,
                        endDateTime: $initialWindowApplied ? $endDateTime : null,
                        pageCount: $pageCount,
                        deltaItemCount: $deltaItemCount,
                        hydrationGetCount: $hydrationGetCount,
                    ),
                );

                throw $exception;
            }

            $processedCount += $this->reconcileLocalOnlyHolidayEvents(
                account: $account,
                sourceSystem: $sourceSystem,
            );

            $checkpoint = $this->syncCheckpointLifecycleService->advance(
                provider: 'microsoft_graph',
                checkpointKey: $checkpointKey,
                calendarAccountId: $calendarAccountId,
                checkpointToken: $latestDeltaToken,
                metadata: $this->telemetryFactory->syncMetadata(
                    syncJobId: $syncJobId,
                    checkpointToken: $existingCheckpoint?->checkpointToken,
                    latestToken: $latestDeltaToken,
                    hasCheckpoint: $existingCheckpoint !== null,
                    initialWindowApplied: $initialWindowApplied,
                    startDateTime: $initialWindowApplied ? $startDateTime : null,
                    endDateTime: $initialWindowApplied ? $endDateTime : null,
                    pageCount: $pageCount,
                    deltaItemCount: $deltaItemCount,
                    hydrationGetCount: $hydrationGetCount,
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
                    pageCount: $pageCount,
                    deltaItemCount: $deltaItemCount,
                    hydrationGetCount: $hydrationGetCount,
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

    private function applyGraphEvent(
        \App\Domain\CalendarAccount\Entities\CalendarAccount $account,
        string $sourceSystem,
        GraphEventResponse $graphEvent,
    ): int
    {
        $calendarAccountId = $account->id;
        $existingLink = $this->eventLinkRepository->findByProviderEventId('microsoft_graph', $graphEvent->providerEventId);
        $existingEvent = $existingLink !== null
            ? $this->calendarEventRepository->findById($existingLink->calendarEventId)
            : $this->calendarEventRepository->findByExternalReference('microsoft_graph', $graphEvent->providerEventId);

        if ($existingLink === null && $existingEvent === null) {
            $ambiguousEvent = $this->calendarEventRepository->findByCalendarAccountAndExternalReference(
                $calendarAccountId,
                $graphEvent->providerEventId,
            );

            if ($ambiguousEvent !== null && $ambiguousEvent->sourceSystem !== 'microsoft_graph') {
                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: 'graph_delta_ignored_ambiguous_external_reference',
                    entityType: 'calendar_event',
                    entityId: $ambiguousEvent->id,
                    status: 'ignored',
                    metadata: [
                        'provider_event_id' => $graphEvent->providerEventId,
                        'matched_source_system' => $ambiguousEvent->sourceSystem,
                        'matched_event_type' => $ambiguousEvent->eventType->value,
                    ],
                );

                return 0;
            }
        }

        if ($this->shouldIgnoreReimportForDeletedInternalEvent($existingLink, $existingEvent, $graphEvent->providerEventId)) {
            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: 'graph_delta_ignored_deleted_internal_event',
                entityType: 'calendar_event',
                entityId: $existingLink?->calendarEventId,
                status: 'ignored',
                metadata: [
                    'provider_event_id' => $graphEvent->providerEventId,
                    'link_status' => $existingLink?->linkStatus,
                ],
            );

            return 0;
        }

        if ($existingEvent !== null && ! $this->eventAuthorityPolicy->canBeOverwrittenByGraph(
            $existingEvent->eventType,
            $existingEvent->sourceSystem,
        )) {
            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: 'graph_delta_ignored_internal_authority',
                entityType: 'calendar_event',
                entityId: $existingEvent->id,
                status: 'ignored',
                metadata: [
                    'provider_event_id' => $graphEvent->providerEventId,
                    'event_type' => $existingEvent->eventType->value,
                ],
            );

            return 0;
        }

        if ($graphEvent->isDeleted) {
            if ($existingLink === null) {
                return 0;
            }

            $event = $existingEvent;

            if ($event === null) {
                return 0;
            }

            $this->calendarEventRepository->softDelete($event->id);
            $this->calendarEventReadModelProjector->markDeleted($event->id);
            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $graphEvent->providerEventId,
                linkStatus: 'deleted',
                lastSyncedAt: now()->toAtomString(),
            );

            return 1;
        }

        $mapping = $this->eventImportMapper->map($account, $graphEvent, $existingEvent);

        $savedEvent = $existingEvent === null
            ? $this->calendarEventRepository->create($mapping->event)
            : $this->calendarEventRepository->update($mapping->event);

        $this->eventLinkRepository->upsert(
            calendarEventId: $savedEvent->id,
            provider: 'microsoft_graph',
            providerEventId: $graphEvent->providerEventId,
            linkStatus: $existingEvent === null ? 'linked' : 'updated',
            lastSyncedAt: now()->toAtomString(),
        );

        $this->calendarEventReadModelProjector->project($savedEvent);

        if ($mapping->timezoneFallback) {
            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: 'graph_timezone_unmapped',
                entityType: 'calendar_event',
                entityId: $savedEvent->id,
                status: 'completed',
                metadata: $mapping->timezoneAuditMetadata,
            );
        }

        return 1;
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

    private function shouldIgnoreReimportForDeletedInternalEvent(
        ?\App\Domain\CalendarEvent\Entities\EventLink $existingLink,
        ?CalendarEvent $existingEvent,
        string $providerEventId,
    ): bool {
        if ($existingLink === null || $existingEvent !== null || $existingLink->linkStatus !== 'deleted') {
            return false;
        }

        $deletedLinkedEvent = $this->calendarEventRepository->findByIdIncludingDeleted($existingLink->calendarEventId);

        if ($deletedLinkedEvent === null || $deletedLinkedEvent->deletedAt === null) {
            return false;
        }

        if ($deletedLinkedEvent->sourceSystem === 'microsoft_graph') {
            return false;
        }

        return $deletedLinkedEvent->externalReference === $providerEventId;
    }

    private function reconcileLocalOnlyHolidayEvents(
        \App\Domain\CalendarAccount\Entities\CalendarAccount $account,
        string $sourceSystem,
    ): int
    {
        $calendarAccountId = $account->id;
        $filters = new \App\Application\DTOs\CalendarEventQueryFilters(
            calendarAccountId: $calendarAccountId,
            eventType: EventType::HOLIDAY,
            status: CalendarEventStatus::ACTIVE,
        );

        $events = $this->calendarEventRepository->search($filters);
        $processed = 0;

        foreach ($events as $event) {
            if ($event->sourceSystem === 'microsoft_graph') {
                continue;
            }

            $link = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

            if ($link !== null && in_array($link->linkStatus, ['linked', 'updated'], true)) {
                continue;
            }

            $this->graphEventCategoryService->ensureCategoryExistsForEventType(
                account: $account,
                eventType: $event->eventType,
                sourceSystem: $sourceSystem,
            );
            $response = $this->graphEventProvider->createAllDayEvent(
                $this->microsoftGraphEventMapper->toCreateRequest($event, $account),
            );

            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $response->providerEventId,
                linkStatus: 'linked',
                lastSyncedAt: now()->toAtomString(),
            );

            $eventWithReference = $this->withProviderExternalReference($event, $response->providerEventId);
            $savedEvent = $this->calendarEventRepository->update($eventWithReference);
            $this->calendarEventReadModelProjector->project($savedEvent);

            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: 'holiday_reconcile_publish_to_graph',
                entityType: 'calendar_event',
                entityId: $event->id,
                status: 'completed',
                metadata: ['provider_event_id' => $response->providerEventId],
            );

            $processed++;
        }

        return $processed;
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
            eventType: $event->eventType,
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
