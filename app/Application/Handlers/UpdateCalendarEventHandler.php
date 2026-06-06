<?php

namespace App\Application\Handlers;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Application\DTOs\UpdateCalendarEventInput;
use App\Application\Services\CalendarAccountReferenceResolver;
use App\Application\Services\CalendarEventMutationGuard;
use App\Application\Services\CalendarEventReadModelProjector;
use App\Application\Services\BlackoutPeriodGraphSyncScheduler;
use App\Application\Services\AuditTrailService;
use App\Application\Services\CalendarGlobalGraphSyncScheduler;
use App\Application\Services\CanonicalCalendarEventMapper;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\EventPublicationResolver;
use App\Application\Services\HomeOfficeGraphSyncScheduler;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Domain\CalendarEvent\Policies\EventAuthorityPolicy;
use App\Support\Utils\CalendarEventGraphMetadata;
use App\Support\Exceptions\CalendarEventNotFoundException;
use DateTimeImmutable;
use Illuminate\Validation\ValidationException;

class UpdateCalendarEventHandler
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $repository,
        private readonly EventAuthorityPolicy $eventAuthorityPolicy,
        private readonly CanonicalCalendarEventMapper $mapper,
        private readonly CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        private readonly CalendarEventMutationGuard $calendarEventMutationGuard,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly HomeOfficeGraphSyncScheduler $homeOfficeGraphSyncScheduler,
        private readonly BlackoutPeriodGraphSyncScheduler $blackoutPeriodGraphSyncScheduler,
        private readonly CalendarGlobalGraphSyncScheduler $calendarGlobalGraphSyncScheduler,
        private readonly AuditTrailService $auditTrailService,
        private readonly EventPublicationResolver $eventPublicationResolver,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
    ) {
    }

    public function handle(string $eventId, UpdateCalendarEventInput $input, AuthenticatedConsumer $consumer): CanonicalCalendarEvent
    {
        $startedAt = hrtime(true);
        $existingEvent = $this->repository->findById($eventId);

        if ($existingEvent === null) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $this->calendarEventMutationGuard->assertConsumerCanMutate($existingEvent, $consumer);
        $this->consumerAuthorizationService->assertCanAccessEvent($consumer, $existingEvent, 'events.update');
        $this->assertOrganizationOverrideAllowed($input->organization, $consumer);

        $eventType = $input->has('event_type') ? $input->eventType : $existingEvent->eventType;
        $this->assertRequiredCalendarAccount($existingEvent, $eventType);
        $startsAt = $input->has('starts_at') ? $input->startsAt : $existingEvent->startsAt;
        $endsAt = $input->has('ends_at') ? $input->endsAt : $existingEvent->endsAt;
        $this->assertTimeRangeIsConsistent($startsAt, $endsAt);
        $this->calendarEventMutationGuard->assertCalendarGlobalPatchHasActiveGraphLink($existingEvent);
        [$location, $locations] = $this->resolveLocations($existingEvent, $input);
        $calendarAccount = $existingEvent->calendarAccountId !== null
            ? $this->calendarAccountReferenceResolver->resolveInput(
                calendarAccountId: $existingEvent->calendarAccountId,
                ownerEmail: null,
                sourceSystem: $existingEvent->sourceSystem,
                organizationContext: $input->organization,
            )
            : null;
        $metadata = CalendarEventGraphMetadata::withGraphData(
            $input->has('metadata') ? $input->metadata : $existingEvent->metadata,
            array_filter([
                'description_format' => $input->has('description_format') ? $input->descriptionFormat : CalendarEventGraphMetadata::string($existingEvent->metadata, 'description_format', 'text'),
                'response_requested' => $input->has('response_requested') ? $input->responseRequested : CalendarEventGraphMetadata::bool($existingEvent->metadata, 'response_requested', true),
                'allow_new_time_proposals' => $input->has('allow_new_time_proposals') ? $input->allowNewTimeProposals : CalendarEventGraphMetadata::bool($existingEvent->metadata, 'allow_new_time_proposals', true),
                'hide_attendees' => $input->has('hide_attendees') ? $input->hideAttendees : CalendarEventGraphMetadata::bool($existingEvent->metadata, 'hide_attendees', false),
                'importance' => $input->has('importance') ? $input->importance : CalendarEventGraphMetadata::string($existingEvent->metadata, 'importance', 'normal'),
                'sensitivity' => $input->has('sensitivity') ? $input->sensitivity : CalendarEventGraphMetadata::string($existingEvent->metadata, 'sensitivity', 'normal'),
                'show_as' => $input->has('show_as') ? $input->showAs : CalendarEventGraphMetadata::string($existingEvent->metadata, 'show_as', 'busy'),
                'locations' => $locations,
                'is_online_meeting' => $input->has('is_online_meeting') ? $input->isOnlineMeeting : CalendarEventGraphMetadata::bool($existingEvent->metadata, 'is_online_meeting', false),
                'online_meeting_provider' => $input->has('online_meeting_provider') ? $input->onlineMeetingProvider : CalendarEventGraphMetadata::string($existingEvent->metadata, 'online_meeting_provider', 'unknown'),
                'online_meeting' => CalendarEventGraphMetadata::map($existingEvent->metadata, 'online_meeting'),
                'recurrence' => $input->has('recurrence') ? $input->recurrence : CalendarEventGraphMetadata::map($existingEvent->metadata, 'recurrence'),
                'response_status' => CalendarEventGraphMetadata::map($existingEvent->metadata, 'response_status'),
                'organizer' => CalendarEventGraphMetadata::map($existingEvent->metadata, 'organizer'),
                'is_organizer' => CalendarEventGraphMetadata::bool($existingEvent->metadata, 'is_organizer'),
            ], static fn (mixed $value): bool => true),
        );

        $event = new CalendarEvent(
            id: $existingEvent->id,
            calendarAccountId: $existingEvent->calendarAccountId,
            ownerEmail: $calendarAccount?->ownerEmail ?? $existingEvent->ownerEmail,
            teamCode: $calendarAccount?->teamCode ?? $existingEvent->teamCode,
            teamName: $calendarAccount?->teamName ?? $existingEvent->teamName,
            sectorCode: $calendarAccount?->sectorCode ?? $existingEvent->sectorCode,
            sectorName: $calendarAccount?->sectorName ?? $existingEvent->sectorName,
            leaderEmail: $calendarAccount?->leaderEmail ?? $existingEvent->leaderEmail,
            organizationResolutionStatus: $calendarAccount?->organizationResolutionStatus->value
                ?? $existingEvent->organizationResolutionStatus,
            eventType: $eventType,
            authority: $this->eventAuthorityPolicy->resolve($eventType, $existingEvent->sourceSystem),
            sourceSystem: $existingEvent->sourceSystem,
            title: $input->has('title') ? (string) $input->title : $existingEvent->title,
            description: $input->has('description') ? $input->description : $existingEvent->description,
            startsAt: $startsAt,
            endsAt: $endsAt,
            timezone: $input->has('timezone') ? (string) $input->timezone : $existingEvent->timezone,
            isAllDay: $input->has('is_all_day') ? (bool) $input->isAllDay : $existingEvent->isAllDay,
            status: $existingEvent->status,
            idempotencyKey: $existingEvent->idempotencyKey,
            externalReference: $input->has('external_reference') ? $input->externalReference : $existingEvent->externalReference,
            metadata: $metadata,
            location: $location,
            attendees: $input->has('attendees') ? $input->attendees : $existingEvent->attendees,
            createdAt: $existingEvent->createdAt,
            updatedAt: new DateTimeImmutable(),
            deletedAt: $existingEvent->deletedAt,
        );

        $updatedEvent = $this->repository->update($event);
        $this->calendarEventReadModelProjector->project($updatedEvent);
        $this->homeOfficeGraphSyncScheduler->scheduleForUpdatedEvent($existingEvent, $updatedEvent);
        $this->blackoutPeriodGraphSyncScheduler->scheduleForUpdatedEvent($existingEvent, $updatedEvent);
        $this->calendarGlobalGraphSyncScheduler->scheduleForUpdatedEvent($existingEvent, $updatedEvent);
        $this->auditTrailService->record(
            sourceSystem: $updatedEvent->sourceSystem,
            operationType: 'calendar_event_update',
            entityType: 'calendar_event',
            entityId: $updatedEvent->id,
            status: 'completed',
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'event_type' => $updatedEvent->eventType->value,
                ...$this->operationalAuditMetadata('events.update', $updatedEvent->calendarAccountId, $updatedEvent->ownerEmail),
            ],
        );

        return $this->eventPublicationResolver->attachToCanonicalEvent(
            $this->mapper->fromDomain($updatedEvent),
        );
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

    private function assertRequiredCalendarAccount(CalendarEvent $event, EventType $eventType): void
    {
        $requiresCalendarAccount = ($event->sourceSystem === 'home_office' && $eventType === EventType::HOME_OFFICE)
            || $eventType === EventType::BLACKOUT_PERIOD
            || $event->sourceSystem === 'calendar_global';

        if (! $requiresCalendarAccount) {
            return;
        }

        if ($event->calendarAccountId !== null) {
            return;
        }

        $eventTypeLabel = match ($eventType) {
            EventType::BLACKOUT_PERIOD => 'blackout_period',
            EventType::PERSONAL_EVENT => $event->sourceSystem === 'calendar_global' ? 'calendar_global' : 'personal_event',
            default => 'home_office',
        };

        throw ValidationException::withMessages([
            'calendar_account_id' => ["The calendar_account_id field is required for {$eventTypeLabel} events."],
        ]);
    }

    private function assertTimeRangeIsConsistent(DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): void
    {
        if ($endsAt > $startsAt) {
            return;
        }

        throw ValidationException::withMessages([
            'ends_at' => ['The ends_at field must be after starts_at after applying updates.'],
        ]);
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<int, array<string, mixed>>|null}
     */
    private function resolveLocations(CalendarEvent $existingEvent, UpdateCalendarEventInput $input): array
    {
        $existingLocations = CalendarEventGraphMetadata::list($existingEvent->metadata, 'locations');

        if ($input->has('locations')) {
            $locations = $input->locations;

            return [$locations[0] ?? null, $locations];
        }

        if ($input->has('location')) {
            $location = $input->location;

            return [$location, $location !== null ? [$location] : null];
        }

        if ($existingLocations !== null) {
            return [$existingLocations[0] ?? $existingEvent->location, $existingLocations];
        }

        return [$existingEvent->location, $existingEvent->location !== null ? [$existingEvent->location] : null];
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
