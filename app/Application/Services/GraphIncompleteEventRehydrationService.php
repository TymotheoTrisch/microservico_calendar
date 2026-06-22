<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\GraphRehydrateIncompleteEventsResult;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Support\Utils\CalendarEventGraphMetadata;
use App\Support\Utils\WindowsTimeZoneMapper;
use DateInterval;
use DateTimeImmutable;
use Throwable;

class GraphIncompleteEventRehydrationService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly GraphEventProviderInterface $graphEventProvider,
        private readonly CalendarEventReadModelProjector $readModelProjector,
        private readonly CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        private readonly WindowsTimeZoneMapper $timeZoneMapper,
    ) {
    }

    public function rehydrate(
        ?string $calendarAccountId,
        ?string $ownerEmail,
        ?string $from,
        ?string $to,
        bool $apply,
        int $limit,
        bool $includeComplete = false,
    ): GraphRehydrateIncompleteEventsResult {
        $account = $this->resolveAccount($calendarAccountId, $ownerEmail);
        $filters = new CalendarEventQueryFilters(
            calendarAccountId: $account->id,
            startsAt: $from !== null ? new DateTimeImmutable($from) : null,
            endsAt: $to !== null ? new DateTimeImmutable($to) : null,
        );
        $events = array_slice($this->calendarEventRepository->search($filters), 0, max(1, $limit));
        $changedEventIds = [];
        $ignoredEventIds = [];
        $failures = [];
        $candidates = 0;
        $userId = $account->providerAccountId ?? $account->ownerEmail;

        foreach ($events as $event) {
            if (! $includeComplete && ! $this->isIncomplete($event)) {
                $ignoredEventIds[] = $event->id;
                continue;
            }

            $link = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

            if ($link === null || ! in_array($link->linkStatus, ['linked', 'updated'], true)) {
                $ignoredEventIds[] = $event->id;
                continue;
            }

            $candidates++;

            try {
                $graphEvent = $this->graphEventProvider->getEvent(new GraphGetEventRequest(
                    userId: $userId,
                    calendarId: $account->providerCalendarId,
                    providerEventId: $link->providerEventId,
                    sourceSystem: $event->sourceSystem,
                ));
                $rehydrated = $this->mergeGraphEvent($event, $graphEvent);

                if (! $this->changed($event, $rehydrated)) {
                    $ignoredEventIds[] = $event->id;
                    continue;
                }

                if ($apply) {
                    $saved = $this->calendarEventRepository->update($rehydrated);
                    $this->eventLinkRepository->upsert(
                        calendarEventId: $saved->id,
                        provider: 'microsoft_graph',
                        providerEventId: $link->providerEventId,
                        linkStatus: 'updated',
                        lastSyncedAt: now()->toAtomString(),
                    );
                    $this->readModelProjector->project($saved);
                }

                $changedEventIds[] = $event->id;
            } catch (Throwable $throwable) {
                $failures[] = [
                    'event_id' => $event->id,
                    'error' => $throwable->getMessage(),
                ];
            }
        }

        return new GraphRehydrateIncompleteEventsResult(
            scanned: count($events),
            candidates: $candidates,
            changed: count($changedEventIds),
            ignored: count($ignoredEventIds),
            failed: count($failures),
            changedEventIds: $changedEventIds,
            ignoredEventIds: $ignoredEventIds,
            failures: $failures,
            dryRun: ! $apply,
        );
    }

    private function resolveAccount(?string $calendarAccountId, ?string $ownerEmail): CalendarAccount
    {
        if ($calendarAccountId !== null && trim($calendarAccountId) !== '') {
            $account = $this->calendarAccountRepository->findById($calendarAccountId);

            if ($account !== null) {
                return $account;
            }
        }

        if ($ownerEmail !== null && trim($ownerEmail) !== '') {
            $account = $this->calendarAccountReferenceResolver->resolveReference(
                reference: $ownerEmail,
                sourceSystem: 'admin_panel',
                requireExistingUuid: false,
            );

            if ($account !== null) {
                return $account;
            }
        }

        throw new \InvalidArgumentException('A valid --calendar-account-id or --owner-email is required.');
    }

    public function isIncomplete(CalendarEvent $event): bool
    {
        $metadata = $event->metadata ?? [];

        return $event->title === 'External event'
            || $event->timezone === 'UTC'
            || $event->attendees === null
            || $event->location === null
            || CalendarEventGraphMetadata::map($metadata, 'organizer') === null
            || CalendarEventGraphMetadata::string($metadata, 'provider_etag') === null
            || CalendarEventGraphMetadata::string($metadata, 'provider_web_link') === null;
    }

    private function mergeGraphEvent(CalendarEvent $event, GraphEventResponse $graphEvent): CalendarEvent
    {
        $now = new DateTimeImmutable();
        $startsAt = $this->toDateTime($graphEvent->startsAt, $event->startsAt, $graphEvent->timezone);
        $endsAt = $this->toDateTime($graphEvent->endsAt, $startsAt->add(new DateInterval('PT1H')), $graphEvent->timezone);
        $limited = $graphEvent->subject === null || trim($graphEvent->subject) === '';
        $metadata = CalendarEventGraphMetadata::withGraphData([
            'provider' => 'microsoft_graph',
            'provider_etag' => $graphEvent->etag,
            'provider_web_link' => $graphEvent->webLink,
            'graph_payload_limited' => $limited ? true : null,
            'graph_payload_limited_reason' => $limited ? 'missing_subject' : null,
            'graph_start_timezone' => $graphEvent->graphStartTimezone,
            'graph_end_timezone' => $graphEvent->graphEndTimezone,
            'graph_original_start_timezone' => $graphEvent->originalStartTimezone,
            'graph_original_end_timezone' => $graphEvent->originalEndTimezone,
            'graph_timezone_resolution' => $graphEvent->timezoneResolution,
            'graph_timezone_unmapped' => $graphEvent->timezoneResolution === 'fallback_unknown_timezone_utc' ? true : null,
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
        ], static fn (mixed $value): bool => $value !== null));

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
            title: $limited ? 'External event' : (string) $graphEvent->subject,
            description: $graphEvent->body,
            startsAt: $startsAt,
            endsAt: $endsAt,
            timezone: $graphEvent->timezone ?? $event->timezone,
            isAllDay: $graphEvent->isAllDay,
            status: $event->status,
            idempotencyKey: $event->idempotencyKey,
            externalReference: $event->externalReference,
            metadata: $metadata,
            location: $graphEvent->location,
            attendees: $graphEvent->attendees,
            createdAt: $event->createdAt,
            updatedAt: $now,
            deletedAt: $event->deletedAt,
        );
    }

    private function changed(CalendarEvent $before, CalendarEvent $after): bool
    {
        return $before->title !== $after->title
            || $before->description !== $after->description
            || $before->startsAt != $after->startsAt
            || $before->endsAt != $after->endsAt
            || $before->timezone !== $after->timezone
            || $before->location !== $after->location
            || $before->attendees !== $after->attendees
            || $before->metadata !== $after->metadata;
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
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function hasExplicitOffset(string $value): bool
    {
        return preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', trim($value)) === 1;
    }
}
