<?php

namespace App\Application\Handlers;

use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\SyncJobRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\SyncOperationAccepted;
use App\Application\Services\AuditTrailService;
use App\Application\Services\BlackoutPeriodGraphSyncScheduler;
use App\Application\Services\CalendarGlobalGraphSyncScheduler;
use App\Application\Services\CalendarEventMutationGuard;
use App\Application\Services\CalendarEventReadModelProjector;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\HomeOfficeGraphSyncScheduler;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Utils\CalendarEventGraphMetadata;
use Illuminate\Validation\ValidationException;

class DeleteCalendarEventHandler
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $repository,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly HomeOfficeGraphSyncScheduler $homeOfficeGraphSyncScheduler,
        private readonly BlackoutPeriodGraphSyncScheduler $blackoutPeriodGraphSyncScheduler,
        private readonly CalendarGlobalGraphSyncScheduler $calendarGlobalGraphSyncScheduler,
        private readonly CalendarEventMutationGuard $calendarEventMutationGuard,
        private readonly AuditTrailService $auditTrailService,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SyncJobRepositoryInterface $syncJobRepository,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
    ) {
    }

    public function handle(string $eventId, AuthenticatedConsumer $consumer, bool $forceDelete = false): ?SyncOperationAccepted
    {
        $startedAt = hrtime(true);
        $event = $this->repository->findById($eventId);

        if ($event === null) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $this->calendarEventMutationGuard->assertConsumerCanMutate($event, $consumer);
        $this->consumerAuthorizationService->assertCanAccessEvent($consumer, $event, 'events.delete');
        $this->assertCalendarGlobalOrganizerMeetingCanBeDeleted($event, $forceDelete);

        if ($event->sourceSystem === 'calendar_global') {
            return $this->handleCalendarGlobalDelete($event, $startedAt);
        }

        $deleted = $this->repository->softDelete($eventId);

        if (! $deleted) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $this->calendarEventReadModelProjector->markDeleted($event->id);
        $this->homeOfficeGraphSyncScheduler->scheduleForDeletedEvent($event);
        $this->blackoutPeriodGraphSyncScheduler->scheduleForDeletedEvent($event);
        $this->calendarGlobalGraphSyncScheduler->scheduleForDeletedEvent($event);
        $this->auditTrailService->record(
            sourceSystem: $event->sourceSystem,
            operationType: 'calendar_event_delete',
            entityType: 'calendar_event',
            entityId: $event->id,
            status: 'completed',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'event_type' => $event->eventType->value,
                ...$this->operationalAuditMetadata('events.delete', $event->calendarAccountId, $event->ownerEmail),
            ],
        );

        return null;
    }

    private function handleCalendarGlobalDelete(
        \App\Domain\CalendarEvent\Entities\CalendarEvent $event,
        int $startedAt,
    ): ?SyncOperationAccepted {
        $link = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

        if ($link !== null && in_array($link->linkStatus, ['linked', 'updated'], true)) {
            if ($event->calendarAccountId === null) {
                throw ValidationException::withMessages([
                    'calendar_account_id' => ['The calendar_account_id field is required to delete a linked Calendar Global event in Microsoft Graph.'],
                ]);
            }

            $syncJob = $this->calendarGlobalGraphSyncScheduler->scheduleForDeletedEvent($event);

            $this->auditTrailService->record(
                sourceSystem: $event->sourceSystem,
                operationType: 'calendar_event_delete',
                entityType: 'calendar_event',
                entityId: $event->id,
                status: 'pending',
                durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
                provider: 'microsoft_graph',
                metadata: [
                    'event_type' => $event->eventType->value,
                    'sync_job_id' => $syncJob?->id,
                    'link_status' => $link->linkStatus,
                    ...$this->operationalAuditMetadata('events.delete', $event->calendarAccountId, $event->ownerEmail),
                ],
            );

            return new SyncOperationAccepted(
                syncJobId: $syncJob->id,
                operation: 'graph_calendar_global_delete',
                status: 'pending',
            );
        }

        if ($link !== null && $link->linkStatus === 'deleted') {
            $this->deleteLocalCalendarGlobalEvent($event, $startedAt, ['link_status' => 'deleted']);

            return null;
        }

        if ($link !== null) {
            throw ValidationException::withMessages([
                'event_id' => [
                    sprintf(
                        'Calendar Global event %s has Microsoft Graph event_link status %s and cannot be safely deleted. Repair the event_link before deleting this event.',
                        $event->id,
                        $link->linkStatus,
                    ),
                ],
            ]);
        }

        if ($this->syncJobRepository->hasMicrosoftGraphHistoryForEvent($event->id)) {
            throw ValidationException::withMessages([
                'event_id' => [
                    sprintf(
                        'Calendar Global event %s has Microsoft Graph sync history but no event_link. Manual reconciliation is required before deleting this event.',
                        $event->id,
                    ),
                ],
            ]);
        }

        $this->deleteLocalCalendarGlobalEvent($event, $startedAt, ['local_only' => true]);

        return null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function deleteLocalCalendarGlobalEvent(
        \App\Domain\CalendarEvent\Entities\CalendarEvent $event,
        int $startedAt,
        array $metadata,
    ): void {
        $deleted = $this->repository->softDelete($event->id);

        if (! $deleted) {
            throw new CalendarEventNotFoundException($event->id);
        }

        $this->calendarEventReadModelProjector->markDeleted($event->id);
        $this->auditTrailService->record(
            sourceSystem: $event->sourceSystem,
            operationType: 'calendar_event_delete',
            entityType: 'calendar_event',
            entityId: $event->id,
            status: 'completed',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'event_type' => $event->eventType->value,
                ...$metadata,
                ...$this->operationalAuditMetadata('events.delete', $event->calendarAccountId, $event->ownerEmail),
            ],
        );
    }

    private function assertCalendarGlobalOrganizerMeetingCanBeDeleted(
        \App\Domain\CalendarEvent\Entities\CalendarEvent $event,
        bool $forceDelete,
    ): void {
        if ($forceDelete) {
            return;
        }

        if ($event->sourceSystem !== 'calendar_global') {
            return;
        }

        if (! $this->hasAttendees($event->attendees)) {
            return;
        }

        if (! $this->isOrganizer($event)) {
            return;
        }

        throw ValidationException::withMessages([
            'event_id' => [
                sprintf(
                    'Calendar Global organizer events with attendees should use POST /api/events/%s/cancel for Outlook cancellation semantics, or resend DELETE with force_delete=true for direct deletion.',
                    $event->id,
                ),
            ],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     */
    private function hasAttendees(?array $attendees): bool
    {
        if ($attendees === null || $attendees === []) {
            return false;
        }

        foreach ($attendees as $attendee) {
            if (! is_array($attendee)) {
                continue;
            }

            $email = trim((string) ($attendee['email'] ?? ''));

            if ($email !== '') {
                return true;
            }
        }

        return false;
    }

    private function isOrganizer(\App\Domain\CalendarEvent\Entities\CalendarEvent $event): bool
    {
        $isOrganizer = CalendarEventGraphMetadata::bool($event->metadata, 'is_organizer');

        if ($isOrganizer === true) {
            return true;
        }

        $organizer = CalendarEventGraphMetadata::map($event->metadata, 'organizer');
        $organizerEmail = is_array($organizer) ? mb_strtolower(trim((string) ($organizer['email'] ?? ''))) : '';
        $ownerEmail = $event->ownerEmail !== null ? mb_strtolower(trim($event->ownerEmail)) : '';

        return $organizerEmail !== '' && $organizerEmail === $ownerEmail;
    }

    /**
     * @return array<string, mixed>
     */
    private function operationalAuditMetadata(string $operation, ?string $targetCalendarAccountId, ?string $targetOwnerEmail): array
    {
        $request = request();
        $actor = $request?->attributes->get('operational_actor');

        return [
            'auth_mode' => $request?->attributes->get('auth_mode'),
            'subject_type' => $request?->attributes->get('subject_type'),
            'api_consumer_id' => $actor instanceof \App\Application\Auth\DTOs\OperationalActor ? $actor->apiConsumerId : null,
            'consumer_id' => $request?->attributes->get('consumer_id'),
            'source_system' => $request?->attributes->get('source_system'),
            'actor_calendar_account_id' => $request?->attributes->get('actor_calendar_account_id'),
            'actor_owner_email' => $request?->attributes->get('actor_owner_email'),
            'target_calendar_account_id' => $targetCalendarAccountId,
            'target_owner_email' => $targetOwnerEmail,
            'operation' => $operation,
            'request_id' => $request?->attributes->get('request_id'),
        ];
    }
}
