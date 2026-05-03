<?php

namespace App\Application\Services;

use App\Application\DTOs\CanonicalCalendarEvent;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Support\Utils\CalendarEventGraphMetadata;
use DateTimeInterface;

class CanonicalCalendarEventMapper
{
    public function fromDomain(CalendarEvent $event, ?array $publication = null): CanonicalCalendarEvent
    {
        $graphFields = CalendarEventGraphMetadata::toCanonicalFields($event->metadata, $event->location);

        return new CanonicalCalendarEvent(
            id: $event->id,
            calendarAccountId: $event->calendarAccountId,
            ownerEmail: $event->ownerEmail,
            teamCode: $event->teamCode,
            teamName: $event->teamName,
            sectorCode: $event->sectorCode,
            sectorName: $event->sectorName,
            leaderEmail: $event->leaderEmail,
            organizationResolutionStatus: $event->organizationResolutionStatus,
            eventType: $event->eventType->value,
            authority: $event->authority->value,
            sourceSystem: $event->sourceSystem,
            title: $event->title,
            description: $event->description,
            startsAt: $event->startsAt->format(DateTimeInterface::ATOM),
            endsAt: $event->endsAt->format(DateTimeInterface::ATOM),
            timezone: $event->timezone,
            isAllDay: $event->isAllDay,
            status: $event->status->value,
            idempotencyKey: $event->idempotencyKey,
            externalReference: $event->externalReference,
            metadata: CalendarEventGraphMetadata::publicMetadata($event->metadata),
            descriptionFormat: (string) $graphFields['description_format'],
            responseRequested: (bool) $graphFields['response_requested'],
            allowNewTimeProposals: (bool) $graphFields['allow_new_time_proposals'],
            hideAttendees: (bool) $graphFields['hide_attendees'],
            importance: (string) $graphFields['importance'],
            sensitivity: (string) $graphFields['sensitivity'],
            showAs: (string) $graphFields['show_as'],
            location: $event->location,
            locations: $graphFields['locations'],
            attendees: $event->attendees,
            isOnlineMeeting: (bool) $graphFields['is_online_meeting'],
            onlineMeetingProvider: (string) $graphFields['online_meeting_provider'],
            onlineMeeting: $graphFields['online_meeting'],
            recurrence: $graphFields['recurrence'],
            responseStatus: $graphFields['response_status'],
            organizer: $graphFields['organizer'],
            isOrganizer: $graphFields['is_organizer'],
            publication: $publication,
            createdAt: $event->createdAt->format(DateTimeInterface::ATOM),
            updatedAt: $event->updatedAt->format(DateTimeInterface::ATOM),
            deletedAt: $event->deletedAt?->format(DateTimeInterface::ATOM),
            publicationDiagnostics: null,
        );
    }
}
