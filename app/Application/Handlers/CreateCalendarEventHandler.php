<?php

namespace App\Application\Handlers;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Application\DTOs\CreateCalendarEventInput;
use App\Application\Services\AuditTrailService;
use App\Application\Services\CalendarAccountReferenceResolver;
use App\Application\Services\CalendarEventGraphPublicationScheduler;
use App\Application\Services\CalendarEventReadModelProjector;
use App\Application\Services\CanonicalCalendarEventMapper;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\EventPublicationResolver;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Policies\EventAuthorityPolicy;
use App\Support\Exceptions\CalendarEventIdempotencyConflictException;
use App\Support\Utils\CalendarEventGraphMetadata;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CreateCalendarEventHandler
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $repository,
        private readonly EventAuthorityPolicy $eventAuthorityPolicy,
        private readonly CanonicalCalendarEventMapper $mapper,
        private readonly CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly CalendarEventGraphPublicationScheduler $graphPublicationScheduler,
        private readonly AuditTrailService $auditTrailService,
        private readonly EventPublicationResolver $eventPublicationResolver,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
    ) {
    }

    public function handle(CreateCalendarEventInput $input, AuthenticatedConsumer $consumer): CanonicalCalendarEvent
    {
        $startedAt = hrtime(true);
        $sourceSystem = $consumer->sourceSystem;

        if ($input->idempotencyKey !== null) {
            $existingEvent = $this->repository->findByIdempotencyKeyIncludingDeleted($sourceSystem, $input->idempotencyKey);

            if ($existingEvent !== null) {
                if ($existingEvent->deletedAt !== null) {
                    throw new CalendarEventIdempotencyConflictException(
                        idempotencyKey: $input->idempotencyKey,
                        calendarEventId: $existingEvent->id,
                    );
                }

                return $this->completeIdempotentResponse($existingEvent, $sourceSystem, $startedAt);
            }
        }

        $this->assertOrganizationOverrideAllowed($input->organization, $consumer);
        $this->assertConsumerCanResolveRequestedAccount($input, $consumer, $sourceSystem);

        $calendarAccount = $this->calendarAccountReferenceResolver->resolveInput(
            calendarAccountId: $input->calendarAccountId,
            ownerEmail: $input->ownerEmail,
            sourceSystem: $sourceSystem,
            organizationContext: $input->organization,
        );

        $resolvedCalendarAccountId = $calendarAccount?->id;
        $this->assertCalendarAccountRequiredByEventPayload($input, $resolvedCalendarAccountId);
        if ($calendarAccount !== null) {
            $this->consumerAuthorizationService->assertCanAccessAccount($consumer, $calendarAccount, 'events.create');
        }
        [$location, $locations] = $this->normalizeLocations($input->location, $input->locations);

        $now = new DateTimeImmutable();
        $metadata = CalendarEventGraphMetadata::withGraphData($input->metadata, [
            'description_format' => $input->descriptionFormat,
            'response_requested' => $input->responseRequested,
            'allow_new_time_proposals' => $input->allowNewTimeProposals,
            'hide_attendees' => $input->hideAttendees,
            'importance' => $input->importance,
            'sensitivity' => $input->sensitivity,
            'show_as' => $input->showAs,
            'locations' => $locations,
            'is_online_meeting' => $input->isOnlineMeeting,
            'online_meeting_provider' => $input->onlineMeetingProvider,
            'online_meeting' => null,
            'recurrence' => $input->recurrence,
            'response_status' => null,
            'organizer' => $calendarAccount?->ownerEmail !== null ? [
                'email' => $calendarAccount->ownerEmail,
                'name' => $calendarAccount->ownerEmail,
            ] : null,
            'is_organizer' => null,
        ]);

        $event = new CalendarEvent(
            id: (string) Str::uuid(),
            calendarAccountId: $resolvedCalendarAccountId,
            ownerEmail: $calendarAccount?->ownerEmail,
            teamCode: $calendarAccount?->teamCode,
            teamName: $calendarAccount?->teamName,
            sectorCode: $calendarAccount?->sectorCode,
            sectorName: $calendarAccount?->sectorName,
            leaderEmail: $calendarAccount?->leaderEmail,
            organizationResolutionStatus: $calendarAccount?->organizationResolutionStatus->value,
            eventType: $input->eventType,
            authority: $this->eventAuthorityPolicy->resolve($input->eventType, $sourceSystem),
            sourceSystem: $sourceSystem,
            title: $input->title,
            description: $input->description,
            startsAt: $input->startsAt,
            endsAt: $input->endsAt,
            timezone: $input->timezone,
            isAllDay: $input->isAllDay,
            status: CalendarEventStatus::ACTIVE,
            idempotencyKey: $input->idempotencyKey,
            externalReference: $input->externalReference,
            metadata: $metadata,
            location: $location,
            attendees: $input->attendees,
            createdAt: $now,
            updatedAt: $now,
            deletedAt: null,
        );

        $this->assertGraphPublicationAllowed($event, $consumer);

        try {
            $createdEvent = $this->repository->create($event);
        } catch (UniqueConstraintViolationException $exception) {
            if (
                $input->idempotencyKey !== null
                && $this->isIdempotencyConstraintViolation($exception)
            ) {
                $conflictingEvent = $this->repository->findByIdempotencyKeyIncludingDeleted($sourceSystem, $input->idempotencyKey);

                if ($conflictingEvent !== null) {
                    if ($conflictingEvent->deletedAt !== null) {
                        throw new CalendarEventIdempotencyConflictException(
                            idempotencyKey: $input->idempotencyKey,
                            calendarEventId: $conflictingEvent->id,
                            previous: $exception,
                        );
                    }

                    return $this->completeIdempotentResponse($conflictingEvent, $sourceSystem, $startedAt);
                }
            }

            throw $exception;
        }

        $this->calendarEventReadModelProjector->project($createdEvent);
        $this->graphPublicationScheduler->scheduleForCreatedEvent($createdEvent);
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_event_create',
            entityType: 'calendar_event',
            entityId: $createdEvent->id,
            status: 'completed',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'event_type' => $createdEvent->eventType->value,
                ...$this->operationalAuditMetadata('events.create', $createdEvent->calendarAccountId, $createdEvent->ownerEmail),
            ],
        );

        return $this->eventPublicationResolver->attachToCanonicalEvent(
            $this->mapper->fromDomain($createdEvent),
        );
    }

    private function completeIdempotentResponse(
        CalendarEvent $existingEvent,
        string $sourceSystem,
        int $startedAt,
    ): CanonicalCalendarEvent {
        $this->calendarEventReadModelProjector->project($existingEvent);
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_event_create',
            entityType: 'calendar_event',
            entityId: $existingEvent->id,
            status: 'completed',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'idempotent' => true,
                ...$this->operationalAuditMetadata('events.create', $existingEvent->calendarAccountId, $existingEvent->ownerEmail),
            ],
        );

        return $this->eventPublicationResolver->attachToCanonicalEvent(
            $this->mapper->fromDomain($existingEvent),
        );
    }

    private function isIdempotencyConstraintViolation(UniqueConstraintViolationException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'calendar_events_source_idempotency_unique')
            || str_contains($message, 'calendar_events.source_system, calendar_events.idempotency_key');
    }

    /**
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $locations
     * @return array{0: array<string, mixed>|null, 1: array<int, array<string, mixed>>|null}
     */
    private function normalizeLocations(?array $location, ?array $locations): array
    {
        if ($locations !== null) {
            return [$locations[0] ?? null, $locations];
        }

        if ($location !== null) {
            return [$location, [$location]];
        }

        return [null, null];
    }

    private function assertOrganizationOverrideAllowed(
        ?\App\Application\DTOs\OrganizationContextInput $organizationContext,
        AuthenticatedConsumer $consumer,
    ): void {
        if ($organizationContext === null) {
            return;
        }

        if ($consumer->can('organization_override')) {
            return;
        }

        throw ValidationException::withMessages([
            'organization' => ['The authenticated consumer is not allowed to provide organization override data.'],
        ]);
    }

    private function assertCalendarAccountRequiredByEventPayload(
        CreateCalendarEventInput $input,
        ?string $resolvedCalendarAccountId,
    ): void
    {
        if ($resolvedCalendarAccountId !== null) {
            return;
        }

        if ($this->graphPublicationScheduler->metadataRequestsGraphPublication($input->metadata)) {
            throw ValidationException::withMessages([
                'calendar_account_id' => ['The owner_email or calendar_account_id field is required for Graph-published events.'],
                'owner_email' => ['The owner_email or calendar_account_id field is required for Graph-published events.'],
            ]);
        }
    }

    private function assertGraphPublicationAllowed(CalendarEvent $event, AuthenticatedConsumer $consumer): void
    {
        if (! $this->graphPublicationScheduler->requiresGraphPublication($event)) {
            return;
        }

        if (in_array('*', $consumer->scopes, true) || in_array('sync.admin', $consumer->scopes, true)) {
            return;
        }

        throw new AccessDeniedHttpException('The authenticated consumer is not allowed to publish events to Microsoft Graph.');
    }

    private function assertConsumerCanResolveRequestedAccount(
        CreateCalendarEventInput $input,
        AuthenticatedConsumer $consumer,
        string $sourceSystem,
    ): void {
        if ($input->ownerEmail !== null) {
            $existingAccount = $this->calendarAccountReferenceResolver->resolveInput(
                calendarAccountId: null,
                ownerEmail: $input->ownerEmail,
                sourceSystem: $sourceSystem,
            );

            if ($existingAccount !== null) {
                $this->consumerAuthorizationService->assertCanAccessAccount($consumer, $existingAccount, 'events.create');

                return;
            }

            throw ValidationException::withMessages([
                'owner_email' => ['The informed owner_email is not registered as a Calendar Account. Use POST /api/calendar-accounts before creating or syncing events.'],
            ]);
        }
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
