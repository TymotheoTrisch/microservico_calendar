<?php

namespace App\Application\Services;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Domain\Shared\Entities\AuditLog;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Mappers\MicrosoftGraphEventMapper;
use App\Support\Context\RequestContextStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class HomeOfficeGraphSyncOperationService
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly GraphEventProviderInterface $graphEventProvider,
        private readonly GraphEventCategoryService $graphEventCategoryService,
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
            $this->graphEventCategoryService->ensureCategoryExistsForEventType(
                account: $account,
                eventType: $event->eventType ?? EventType::HOME_OFFICE,
                sourceSystem: $sourceSystem,
            );
            $existingLink = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

            if ($existingLink !== null && in_array($existingLink->linkStatus, ['linked', 'updated'], true)) {
                $response = $this->graphEventProvider->updateEvent(
                    $this->graphEventMapper->toUpdateRequest($event, $account, $existingLink->providerEventId),
                );

                $this->eventLinkRepository->upsert(
                    calendarEventId: $event->id,
                    provider: 'microsoft_graph',
                    providerEventId: $response->providerEventId,
                    linkStatus: 'updated',
                    lastSyncedAt: now()->toAtomString(),
                );
                $this->calendarEventReadModelProjector->project($event);

                $this->syncJobWriteRepository->markCompleted($syncJobId);
                $this->writeAudit($sourceSystem, 'graph_home_office_create', $event->id, 'completed');

                return;
            }

            $response = $this->graphEventProvider->createAllDayEvent(
                $this->graphEventMapper->toCreateRequest($event, $account),
            );

            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $response->providerEventId,
                linkStatus: 'linked',
                lastSyncedAt: now()->toAtomString(),
            );
            $this->calendarEventReadModelProjector->project($event);

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_home_office_create', $event->id, 'completed');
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
            $this->graphEventCategoryService->ensureCategoryExistsForEventType(
                account: $account,
                eventType: $event->eventType ?? EventType::HOME_OFFICE,
                sourceSystem: $sourceSystem,
            );
            $existingLink = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

            if ($existingLink === null || $existingLink->linkStatus === 'deleted') {
                $response = $this->graphEventProvider->createAllDayEvent(
                    $this->graphEventMapper->toCreateRequest($event, $account),
                );

                $this->eventLinkRepository->upsert(
                    calendarEventId: $event->id,
                    provider: 'microsoft_graph',
                    providerEventId: $response->providerEventId,
                    linkStatus: 'linked',
                    lastSyncedAt: now()->toAtomString(),
                );
                $this->calendarEventReadModelProjector->project($event);

                $this->syncJobWriteRepository->markCompleted($syncJobId);
                $this->writeAudit($sourceSystem, 'graph_home_office_update', $event->id, 'completed');

                return;
            }

            $response = $this->graphEventProvider->updateEvent(
                $this->graphEventMapper->toUpdateRequest($event, $account, $existingLink->providerEventId),
            );

            $this->eventLinkRepository->upsert(
                calendarEventId: $event->id,
                provider: 'microsoft_graph',
                providerEventId: $response->providerEventId,
                linkStatus: 'updated',
                lastSyncedAt: now()->toAtomString(),
            );
            $this->calendarEventReadModelProjector->project($event);

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_home_office_update', $event->id, 'completed');
        });
    }

    public function executeDelete(string $eventId, string $syncJobId, string $sourceSystem): void
    {
        $this->executeWithLock($eventId, 'delete', function () use ($eventId, $syncJobId, $sourceSystem): void {
            $syncJob = $this->getSyncJob($syncJobId);

            if ($syncJob->status === 'completed') {
                return;
            }

            $this->syncJobWriteRepository->markProcessing($syncJobId);
            $event = $this->calendarEventRepository->findById($eventId);
            $calendarAccountId = $event?->calendarAccountId ?? ($syncJob->payload['calendar_account_id'] ?? null);
            $account = $this->requireCalendarAccountById($calendarAccountId);
            $existingLink = $this->eventLinkRepository->findByEventAndProvider($eventId, 'microsoft_graph');

            if ($existingLink === null || $existingLink->linkStatus === 'deleted') {
                $this->syncJobWriteRepository->markCompleted($syncJobId);
                $this->writeAudit($sourceSystem, 'graph_home_office_delete', $eventId, 'completed');

                return;
            }

            $this->graphEventProvider->deleteEvent(
                $this->graphEventMapper->toDeleteRequest(
                    account: $account,
                    providerEventId: $existingLink->providerEventId,
                    sourceSystem: $sourceSystem,
                ),
            );

            $this->eventLinkRepository->upsert(
                calendarEventId: $eventId,
                provider: 'microsoft_graph',
                providerEventId: $existingLink->providerEventId,
                linkStatus: 'deleted',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->syncJobWriteRepository->markCompleted($syncJobId);
            $this->writeAudit($sourceSystem, 'graph_home_office_delete', $eventId, 'completed');
        });
    }

    private function executeWithLock(string $eventId, string $operation, callable $callback): void
    {
        $lock = Cache::lock(sprintf('graph:home_office:%s:%s', $operation, $eventId), 30);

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
                message: 'calendar_account_id is required for home_office Graph synchronization.',
                errorCode: 'HOME_OFFICE_CALENDAR_ACCOUNT_REQUIRED',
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
