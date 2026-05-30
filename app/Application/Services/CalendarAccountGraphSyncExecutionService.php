<?php

namespace App\Application\Services;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Domain\CalendarEvent\Policies\EventAuthorityPolicy;
use App\Domain\Shared\Entities\AuditLog;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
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
use App\Support\Context\RequestContextStore;
use App\Support\Enums\SyncJobType;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Utils\CalendarEventGraphMetadata;
use App\Support\Utils\WindowsTimeZoneMapper;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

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
        private readonly ExternalGraphEventClassifier $externalGraphEventClassifier,
        private readonly GraphEventCategoryService $graphEventCategoryService,
        private readonly MicrosoftGraphEventMapper $microsoftGraphEventMapper,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly EntraOrganizationResolverService $entraOrganizationResolverService,
        private readonly AuditLogRepositoryInterface $auditLogRepository,
        private readonly RequestContextStore $requestContextStore,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
        private readonly WindowsTimeZoneMapper $timeZoneMapper,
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
                $this->writeAudit(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->rangeSyncTelemetryMetadata(
                        syncJobId: $syncJobId,
                        startsAt: $startsAt,
                        endsAt: $endsAt,
                        rangeItemCount: $rangeItemCount,
                        hydrationGetCount: $hydrationGetCount,
                    ),
                );

                throw $exception;
            } catch (GraphIntegrationException $exception) {
                $this->writeAudit(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->rangeSyncTelemetryMetadata(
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

            $this->writeAudit(
                sourceSystem: $sourceSystem,
                operationType: $mode,
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'completed',
                metadata: $this->rangeSyncTelemetryMetadata(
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
                $metadata = $this->syncTelemetryMetadata(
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

                $this->writeAudit(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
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
                $this->writeAudit(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->syncTelemetryMetadata(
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
                $this->writeAudit(
                    sourceSystem: $sourceSystem,
                    operationType: $mode,
                    entityType: 'calendar_account',
                    entityId: $calendarAccountId,
                    status: 'failed',
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    metadata: $this->syncTelemetryMetadata(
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
                metadata: $this->syncTelemetryMetadata(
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

            $this->writeAudit(
                sourceSystem: $sourceSystem,
                operationType: $mode,
                entityType: 'calendar_account',
                entityId: $calendarAccountId,
                status: 'completed',
                metadata: $this->syncTelemetryMetadata(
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
                $this->writeAudit(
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
            $this->writeAudit(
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
            $this->writeAudit(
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

        $eventType = $existingEvent?->eventType
            ?? $this->externalGraphEventClassifier->classify(
                subject: $graphEvent->subject ?? '',
                isAllDay: $graphEvent->isAllDay,
                categories: $graphEvent->categories,
            );
        $now = new DateTimeImmutable();
        $startsAt = $this->toDateTime($graphEvent->startsAt, $now, $graphEvent->timezone);
        $endsAt = $this->toDateTime($graphEvent->endsAt, $startsAt->add(new DateInterval('PT1H')), $graphEvent->timezone);
        $limitedGraphPayload = $graphEvent->subject === null || trim($graphEvent->subject) === '';
        $timezoneFallback = $graphEvent->timezoneResolution === 'fallback_unknown_timezone_utc';

        $event = new CalendarEvent(
            id: $existingEvent?->id ?? (string) Str::uuid(),
            calendarAccountId: $calendarAccountId,
            ownerEmail: $account->ownerEmail,
            teamCode: $account->teamCode,
            teamName: $account->teamName,
            sectorCode: $account->sectorCode,
            sectorName: $account->sectorName,
            leaderEmail: $account->leaderEmail,
            organizationResolutionStatus: $account->organizationResolutionStatus->value,
            eventType: $eventType,
            authority: $this->eventAuthorityPolicy->resolve(
                $eventType,
                $existingEvent?->sourceSystem ?? 'microsoft_graph',
            ),
            sourceSystem: $existingEvent?->sourceSystem ?? 'microsoft_graph',
            title: $graphEvent->subject !== null && $graphEvent->subject !== '' ? $graphEvent->subject : 'External event',
            description: $graphEvent->body,
            startsAt: $startsAt,
            endsAt: $endsAt,
            timezone: $graphEvent->timezone ?? 'UTC',
            isAllDay: $graphEvent->isAllDay,
            status: CalendarEventStatus::ACTIVE,
            idempotencyKey: null,
            externalReference: $existingEvent?->externalReference ?? $graphEvent->providerEventId,
            metadata: CalendarEventGraphMetadata::withGraphData([
                'provider' => 'microsoft_graph',
                'provider_etag' => $graphEvent->etag,
                'provider_web_link' => $graphEvent->webLink,
                'graph_payload_limited' => $limitedGraphPayload ? true : null,
                'graph_payload_limited_reason' => $limitedGraphPayload ? 'missing_subject' : null,
                'graph_start_timezone' => $graphEvent->graphStartTimezone,
                'graph_end_timezone' => $graphEvent->graphEndTimezone,
                'graph_original_start_timezone' => $graphEvent->originalStartTimezone,
                'graph_original_end_timezone' => $graphEvent->originalEndTimezone,
                'graph_timezone_resolution' => $graphEvent->timezoneResolution,
                'graph_timezone_unmapped' => $timezoneFallback ? true : null,
            ], array_filter([
                'description_format' => $graphEvent->descriptionFormat,
                'response_requested' => $graphEvent->responseRequested,
                'allow_new_time_proposals' => $graphEvent->allowNewTimeProposals,
                'hide_attendees' => $graphEvent->hideAttendees,
                'importance' => $graphEvent->importance,
                'sensitivity' => $graphEvent->sensitivity,
                'show_as' => $graphEvent->showAs,
                'locations' => $graphEvent->locations,
                'is_online_meeting' => $graphEvent->isOnlineMeeting,
                'online_meeting_provider' => $graphEvent->onlineMeetingProvider,
                'online_meeting' => $graphEvent->onlineMeeting,
                'recurrence' => $graphEvent->recurrence,
                'response_status' => $graphEvent->responseStatus,
                'organizer' => $graphEvent->organizer,
                'is_organizer' => $graphEvent->isOrganizer,
            ], static fn (mixed $value): bool => $value !== null)),
            location: $graphEvent->location,
            attendees: $graphEvent->attendees,
            createdAt: $existingEvent?->createdAt ?? $now,
            updatedAt: $now,
            deletedAt: null,
        );

        $savedEvent = $existingEvent === null
            ? $this->calendarEventRepository->create($event)
            : $this->calendarEventRepository->update($event);

        $this->eventLinkRepository->upsert(
            calendarEventId: $savedEvent->id,
            provider: 'microsoft_graph',
            providerEventId: $graphEvent->providerEventId,
            linkStatus: $existingEvent === null ? 'linked' : 'updated',
            lastSyncedAt: now()->toAtomString(),
        );

        $this->calendarEventReadModelProjector->project($savedEvent);

        if ($timezoneFallback) {
            $this->writeAudit(
                sourceSystem: $sourceSystem,
                operationType: 'graph_timezone_unmapped',
                entityType: 'calendar_event',
                entityId: $savedEvent->id,
                status: 'completed',
                metadata: [
                    'provider_event_id' => $graphEvent->providerEventId,
                    'graph_start_timezone' => $graphEvent->graphStartTimezone,
                    'graph_end_timezone' => $graphEvent->graphEndTimezone,
                    'graph_original_start_timezone' => $graphEvent->originalStartTimezone,
                    'graph_original_end_timezone' => $graphEvent->originalEndTimezone,
                    'fallback_timezone' => $graphEvent->timezone,
                ],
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

            $this->writeAudit(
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

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function writeAudit(
        string $sourceSystem,
        string $operationType,
        string $entityType,
        ?string $entityId,
        string $status,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        ?array $metadata = null,
    ): void {
        $context = $this->requestContextStore->context();

        $this->auditLogRepository->create(new AuditLog(
            id: (string) Str::uuid(),
            requestId: $context->requestId,
            correlationId: $context->correlationId,
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: $entityType,
            entityId: $entityId,
            provider: 'microsoft_graph',
            status: $status,
            durationMs: null,
            errorCode: $errorCode,
            errorMessage: $this->sensitiveDataSanitizer->sanitizeMessage($errorMessage),
            metadata: $this->sensitiveDataSanitizer->maskArray($metadata),
            createdAt: now()->toImmutable(),
        ));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function syncTelemetryMetadata(
        string $syncJobId,
        ?string $checkpointToken,
        ?string $latestToken,
        bool $hasCheckpoint,
        bool $initialWindowApplied,
        ?string $startDateTime,
        ?string $endDateTime,
        int $pageCount,
        int $deltaItemCount,
        int $hydrationGetCount,
        array $extra = [],
    ): array {
        return array_replace([
            'sync_job_id' => $syncJobId,
            'has_checkpoint' => $hasCheckpoint,
            'checkpoint_token_present' => $checkpointToken !== null && $checkpointToken !== '',
            'latest_token_present' => $latestToken !== null && $latestToken !== '',
            'initial_window_applied' => $initialWindowApplied,
            'initial_window_start' => $startDateTime,
            'initial_window_end' => $endDateTime,
            'pages_processed' => $pageCount,
            'delta_items_seen' => $deltaItemCount,
            'hydration_gets' => $hydrationGetCount,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function rangeSyncTelemetryMetadata(
        string $syncJobId,
        string $startsAt,
        string $endsAt,
        int $rangeItemCount,
        int $hydrationGetCount,
        array $extra = [],
    ): array {
        return array_replace([
            'sync_job_id' => $syncJobId,
            'range_start' => $startsAt,
            'range_end' => $endsAt,
            'range_items_seen' => $rangeItemCount,
            'hydration_gets' => $hydrationGetCount,
            'checkpoint_advanced' => false,
        ], $extra);
    }

    private function toDateTime(?string $value, DateTimeImmutable $fallback, ?string $timezone): DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return $fallback;
        }

        try {
            if (! $this->hasExplicitOffset($value)) {
                return new DateTimeImmutable($value, $this->timeZoneMapper->resolve($timezone));
            }

            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function hasExplicitOffset(string $value): bool
    {
        return preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', trim($value)) === 1;
    }
}
