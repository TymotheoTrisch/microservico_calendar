<?php

namespace App\Application\Services;

use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Policies\EventAuthorityPolicy;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Support\Utils\CalendarEventGraphMetadata;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Str;

class GraphEventImportMapper
{
    public function __construct(
        private readonly EventAuthorityPolicy $eventAuthorityPolicy,
        private readonly ExternalGraphEventClassifier $externalGraphEventClassifier,
        private readonly GraphEventDateResolver $dateResolver,
    ) {
    }

    public function map(
        CalendarAccount $account,
        GraphEventResponse $graphEvent,
        ?CalendarEvent $existingEvent,
    ): GraphEventImportMapping {
        $eventType = $existingEvent?->eventType
            ?? $this->externalGraphEventClassifier->classify(
                subject: $graphEvent->subject ?? '',
                isAllDay: $graphEvent->isAllDay,
                categories: $graphEvent->categories,
            );
        $now = new DateTimeImmutable();
        $startsAt = $this->dateResolver->toDateTime($graphEvent->startsAt, $now, $graphEvent->timezone);
        $endsAt = $this->dateResolver->toDateTime($graphEvent->endsAt, $startsAt->add(new DateInterval('PT1H')), $graphEvent->timezone);
        $limitedGraphPayload = $graphEvent->subject === null || trim($graphEvent->subject) === '';
        $timezoneFallback = $graphEvent->timezoneResolution === 'fallback_unknown_timezone_utc';

        $event = new CalendarEvent(
            id: $existingEvent?->id ?? (string) Str::uuid(),
            calendarAccountId: $account->id,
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

        return new GraphEventImportMapping(
            event: $event,
            timezoneFallback: $timezoneFallback,
            timezoneAuditMetadata: [
                'provider_event_id' => $graphEvent->providerEventId,
                'graph_start_timezone' => $graphEvent->graphStartTimezone,
                'graph_end_timezone' => $graphEvent->graphEndTimezone,
                'graph_original_start_timezone' => $graphEvent->originalStartTimezone,
                'graph_original_end_timezone' => $graphEvent->originalEndTimezone,
                'fallback_timezone' => $graphEvent->timezone,
            ],
        );
    }
}
