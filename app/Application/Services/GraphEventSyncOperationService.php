<?php

namespace App\Application\Services;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphCategoryProvisionerInterface;
use App\Application\Contracts\GraphEventActionProviderInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Entities\EventLink;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\Shared\Entities\AuditLog;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Integrations\MicrosoftGraph\DTOs\GraphCancelEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEnsureCategoryRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphForwardEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphRespondToEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Mappers\MicrosoftGraphEventMapper;
use App\Support\Context\RequestContextStore;
use App\Support\Utils\CalendarEventGraphMetadata;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GraphEventSyncOperationService
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly GraphEventProviderInterface $graphEventProvider,
        private readonly GraphEventActionProviderInterface $graphEventActionProvider,
        private readonly GraphCategoryProvisionerInterface $graphCategoryProvisioner,
        private readonly MicrosoftGraphEventMapper $graphEventMapper,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly AuditLogRepositoryInterface $auditLogRepository,
        private readonly RequestContextStore $requestContextStore,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    public function executeCreate(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'create', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->requireEvent($eventId);
            $account = $this->requireCalendarAccount($event, $syncJob->payload);
            $existingLink = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

            if ($existingLink !== null && in_array($existingLink->linkStatus, ['linked', 'updated'], true)) {
                $this->syncJobWriteRepository->markCompleted($syncJobId);
                $this->writeAudit($sourceSystem, 'graph_event_create', $event->id, 'completed');

                return;
            }

            if ($existingLink !== null) {
                $this->failUnsafeCreateWithExistingLink($event, $existingLink);
            }

            $request = $this->graphEventMapper->toCreateRequest($event, $account);
            $this->ensureCategoriesExist($request);

            $response = $this->graphEventProvider->createAllDayEvent($request);

            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $response->providerEventId,
                linkStatus: 'linked',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->calendarEventReadModelProjector->project($event);

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_event_create', $event->id, 'completed');
        });
    }

    public function executeUpdate(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'update', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->requireEvent($eventId);
            $account = $this->requireCalendarAccount($event, $syncJob->payload);
            $existingLink = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

            if ($existingLink === null || $existingLink->linkStatus === 'deleted') {
                $this->failMissingLinkForUpdate($event, $existingLink);
            }

            $request = $this->graphEventMapper->toUpdateRequest($event, $account, $existingLink->providerEventId);
            $this->ensureCategoriesExist($request);

            $response = $this->graphEventProvider->updateEvent($request);

            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $response->providerEventId,
                linkStatus: 'updated',
                lastSyncedAt: now()->toAtomString(),
            );
            $this->calendarEventReadModelProjector->project($event);

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_event_update', $event->id, 'completed');
        });
    }

    private function ensureCategoriesExist(GraphCreateEventRequest|GraphUpdateEventRequest $request): void
    {
        foreach (array_values(array_unique($request->categories ?? [])) as $category) {
            $displayName = is_string($category) ? trim($category) : '';
            if ($displayName === '') {
                continue;
            }

            $this->graphCategoryProvisioner->ensureCategoryExists(new GraphEnsureCategoryRequest(
                userId: $request->userId,
                displayName: $displayName,
                color: null,
                sourceSystem: $request->sourceSystem,
            ));
        }
    }

    public function executeDelete(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'delete', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->calendarEventRepository->findByIdIncludingDeleted($eventId);
            $calendarAccountId = $event?->calendarAccountId ?? ($syncJob->payload['calendar_account_id'] ?? null);
            $existingLink = $this->eventLinkRepository->findByEventAndProvider($eventId, 'microsoft_graph');

            if ($existingLink === null) {
                throw new GraphPermanentException(
                    message: "Calendar event {$eventId} is not linked to a Microsoft Graph event.",
                    errorCode: 'GRAPH_EVENT_LINK_NOT_FOUND',
                    statusCode: 422,
                );
            }

            if ($existingLink->linkStatus === 'deleted') {
                $this->finalizeLocalDelete($eventId);
                $this->syncJobWriteRepository->markCompleted($syncJobId);
                $this->writeAudit($sourceSystem, 'graph_event_delete', $eventId, 'completed');

                return;
            }

            if (! in_array($existingLink->linkStatus, ['linked', 'updated'], true)) {
                throw new GraphPermanentException(
                    message: "Calendar event {$eventId} does not have an active Microsoft Graph link.",
                    errorCode: 'GRAPH_EVENT_LINK_NOT_ACTIVE',
                    statusCode: 422,
                );
            }

            $account = $this->requireCalendarAccountById($calendarAccountId);

            $this->graphEventProvider->deleteEvent(
                $this->graphEventMapper->toDeleteRequest($account, $existingLink->providerEventId, $sourceSystem),
            );

            $this->eventLinkRepository->upsert(
                calendarEventId: $eventId,
                provider: 'microsoft_graph',
                providerEventId: $existingLink->providerEventId,
                linkStatus: 'deleted',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->finalizeLocalDelete($eventId);
            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_event_delete', $eventId, 'completed');
        });
    }

    public function executeRespond(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'respond', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->requireCalendarGlobalActionEvent($eventId);
            $account = $this->requireCalendarAccount($event, $syncJob->payload);
            $providerEventId = $this->requireProviderEventId($event->id, $syncJob->payload);
            $action = (string) ($syncJob->payload['action'] ?? 'accept');

            $this->graphEventActionProvider->respondToEvent(new GraphRespondToEventRequest(
                userId: $account->providerAccountId ?? $account->ownerEmail,
                calendarId: $account->providerCalendarId,
                providerEventId: $providerEventId,
                action: $action,
                comment: $this->nullableString($syncJob->payload['comment'] ?? null),
                sendResponse: (bool) ($syncJob->payload['send_response'] ?? true),
                proposedNewTime: is_array($syncJob->payload['proposed_new_time'] ?? null)
                    ? $syncJob->payload['proposed_new_time']
                    : null,
                sourceSystem: $sourceSystem,
            ));

            $updatedEvent = $this->withMetadataOverride(
                event: $event,
                graphData: [
                    'response_status' => [
                        'response' => $this->normalizeResponseStatusValue($action),
                        'time' => now()->toImmutable()->format(\DateTimeInterface::ATOM),
                    ],
                ],
            );
            $this->calendarEventRepository->update($updatedEvent);
            $this->calendarEventReadModelProjector->project($updatedEvent);
            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $providerEventId,
                linkStatus: 'updated',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_event_respond', $eventId, 'completed');
        });
    }

    public function executeCancel(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'cancel', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->requireCalendarGlobalActionEvent($eventId);
            $account = $this->requireCalendarAccount($event, $syncJob->payload);
            $providerEventId = $this->requireProviderEventId($event->id, $syncJob->payload);

            $this->graphEventActionProvider->cancelCalendarEvent(new GraphCancelEventRequest(
                userId: $account->providerAccountId ?? $account->ownerEmail,
                calendarId: $account->providerCalendarId,
                providerEventId: $providerEventId,
                comment: $this->nullableString($syncJob->payload['comment'] ?? null),
                sourceSystem: $sourceSystem,
            ));

            $updatedEvent = $this->withStatus(
                $this->withMetadataOverride(
                    event: $event,
                    graphData: [
                        'is_cancelled' => true,
                    ],
                ),
                CalendarEventStatus::CANCELLED,
            );
            $this->calendarEventRepository->update($updatedEvent);
            $this->calendarEventReadModelProjector->project($updatedEvent);
            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $providerEventId,
                linkStatus: 'updated',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_event_cancel', $eventId, 'completed');
        });
    }

    public function executeForward(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'forward', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->requireCalendarGlobalActionEvent($eventId);
            $account = $this->requireCalendarAccount($event, $syncJob->payload);
            $providerEventId = $this->requireProviderEventId($event->id, $syncJob->payload);

            $this->graphEventActionProvider->forwardEvent(new GraphForwardEventRequest(
                userId: $account->providerAccountId ?? $account->ownerEmail,
                calendarId: $account->providerCalendarId,
                providerEventId: $providerEventId,
                comment: $this->nullableString($syncJob->payload['comment'] ?? null),
                recipients: is_array($syncJob->payload['recipients'] ?? null)
                    ? $syncJob->payload['recipients']
                    : [],
                sourceSystem: $sourceSystem,
            ));

            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $providerEventId,
                linkStatus: 'updated',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_event_forward', $eventId, 'completed');
        });
    }

    private function executeWithLock(string $eventId, string $operation, callable $callback): void
    {
        $lock = Cache::lock(sprintf('graph:calendar_global:%s:%s', $operation, $eventId), 30);

        if (! $lock->get()) {
            return;
        }

        try {
            $callback();
        } finally {
            $lock->release();
        }
    }

    private function getSyncJob(string $syncJobId): \App\Domain\Shared\Entities\SyncJob
    {
        $syncJob = $this->syncJobWriteRepository->findById($syncJobId);

        if ($syncJob === null) {
            throw new GraphPermanentException(
                message: "Sync job {$syncJobId} was not found.",
                errorCode: 'SYNC_JOB_NOT_FOUND',
                statusCode: 404,
            );
        }

        return $syncJob;
    }

    private function requireEvent(string $eventId): CalendarEvent
    {
        $event = $this->calendarEventRepository->findById($eventId);

        if ($event === null) {
            throw new GraphPermanentException(
                message: "Calendar event {$eventId} was not found for Graph synchronization.",
                errorCode: 'CALENDAR_EVENT_NOT_FOUND',
                statusCode: 404,
            );
        }

        return $event;
    }

    private function requireCalendarGlobalActionEvent(string $eventId): CalendarEvent
    {
        return $this->requireEvent($eventId);
    }

    /**
     * @param  array<string, mixed>|null  $syncPayload
     */
    private function requireCalendarAccount(CalendarEvent $event, ?array $syncPayload): \App\Domain\CalendarAccount\Entities\CalendarAccount
    {
        $calendarAccountId = $event->calendarAccountId ?? ($syncPayload['calendar_account_id'] ?? null);

        return $this->requireCalendarAccountById($calendarAccountId);
    }

    private function requireCalendarAccountById(?string $calendarAccountId): \App\Domain\CalendarAccount\Entities\CalendarAccount
    {
        if ($calendarAccountId === null) {
            throw new GraphPermanentException(
                message: 'calendar_account_id is required for Microsoft Graph synchronization.',
                errorCode: 'GRAPH_CALENDAR_ACCOUNT_REQUIRED',
                statusCode: 422,
            );
        }

        $account = $this->calendarAccountRepository->findById($calendarAccountId);

        if ($account === null) {
            throw new GraphPermanentException(
                message: "Calendar account {$calendarAccountId} was not found.",
                errorCode: 'CALENDAR_ACCOUNT_NOT_FOUND',
                statusCode: 404,
            );
        }

        return $account;
    }

    /**
     * @param  array<string, mixed>|null  $syncPayload
     */
    private function requireProviderEventId(string $eventId, ?array $syncPayload): string
    {
        $existingLink = $this->eventLinkRepository->findByEventAndProvider($eventId, 'microsoft_graph');

        if ($existingLink !== null && ! in_array($existingLink->linkStatus, ['linked', 'updated'], true)) {
            throw new GraphPermanentException(
                message: "Calendar event {$eventId} does not have an active Microsoft Graph link.",
                errorCode: 'GRAPH_EVENT_LINK_NOT_ACTIVE',
                statusCode: 422,
            );
        }

        $providerEventId = $existingLink?->providerEventId ?? ($syncPayload['provider_event_id'] ?? null);

        if (! is_string($providerEventId) || trim($providerEventId) === '') {
            throw new GraphPermanentException(
                message: "Calendar event {$eventId} is not linked to a Microsoft Graph event.",
                errorCode: 'GRAPH_EVENT_LINK_NOT_FOUND',
                statusCode: 422,
            );
        }

        return $providerEventId;
    }

    private function finalizeLocalDelete(string $eventId): void
    {
        $event = $this->calendarEventRepository->findByIdIncludingDeleted($eventId);

        if ($event !== null && $event->deletedAt === null) {
            $this->calendarEventRepository->softDelete($eventId);
        }

        $this->calendarEventReadModelProjector->markDeleted($eventId);
    }

    private function failUnsafeCreateWithExistingLink(CalendarEvent $event, EventLink $existingLink): never
    {
        throw new GraphPermanentException(
            message: sprintf(
                'Calendar event %s already has Microsoft Graph link status %s. Refusing to create a new Graph event automatically.',
                $event->id,
                $existingLink->linkStatus,
            ),
            errorCode: 'GRAPH_LINK_UNSAFE_FOR_CREATE',
            statusCode: 409,
        );
    }

    private function failMissingLinkForUpdate(CalendarEvent $event, ?EventLink $existingLink): never
    {
        $linkStatus = $existingLink?->linkStatus ?? 'missing';

        throw new GraphPermanentException(
            message: sprintf(
                'Calendar event %s cannot be updated in Microsoft Graph because its event_link is %s. Manual reconciliation is required to avoid duplicate Graph events.',
                $event->id,
                $linkStatus,
            ),
            errorCode: 'GRAPH_LINK_REQUIRED_FOR_UPDATE',
            statusCode: 409,
        );
    }

    /**
     * @param  array<string, mixed>  $graphData
     */
    private function withMetadataOverride(CalendarEvent $event, array $graphData): CalendarEvent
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
            externalReference: $event->externalReference,
            metadata: CalendarEventGraphMetadata::withGraphData($event->metadata, $graphData),
            location: $event->location,
            attendees: $event->attendees,
            createdAt: $event->createdAt,
            updatedAt: now()->toImmutable(),
            deletedAt: $event->deletedAt,
        );
    }

    private function withStatus(CalendarEvent $event, CalendarEventStatus $status): CalendarEvent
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
            status: $status,
            idempotencyKey: $event->idempotencyKey,
            externalReference: $event->externalReference,
            metadata: $event->metadata,
            location: $event->location,
            attendees: $event->attendees,
            createdAt: $event->createdAt,
            updatedAt: now()->toImmutable(),
            deletedAt: $event->deletedAt,
        );
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeResponseStatusValue(string $action): string
    {
        return match ($action) {
            'accept' => 'accepted',
            'decline' => 'declined',
            'tentative' => 'tentativelyAccepted',
            default => $action,
        };
    }

    private function writeAudit(
        string $sourceSystem,
        string $operationType,
        string $entityId,
        string $status,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): void {
        $context = $this->requestContextStore->context();

        $this->auditLogRepository->create(new AuditLog(
            id: (string) Str::uuid(),
            requestId: $context->requestId,
            correlationId: $context->correlationId,
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: 'calendar_event',
            entityId: $entityId,
            provider: 'microsoft_graph',
            status: $status,
            durationMs: null,
            errorCode: $errorCode,
            errorMessage: $this->sensitiveDataSanitizer->sanitizeMessage($errorMessage),
            metadata: null,
            createdAt: now()->toImmutable(),
        ));
    }
}
