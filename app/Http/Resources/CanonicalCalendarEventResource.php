<?php

namespace App\Http\Resources;

use App\Application\DTOs\CanonicalCalendarEvent;
use App\Support\Utils\ApiDateTimeFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CanonicalCalendarEvent */
class CanonicalCalendarEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ApiDateTimeFormatter $dateTimeFormatter */
        $dateTimeFormatter = app(ApiDateTimeFormatter::class);

        return [
            'id' => $this->id,
            'calendar_account_id' => $this->calendarAccountId,
            'owner_email' => $this->ownerEmail,
            'team_code' => $this->teamCode,
            'team_name' => $this->teamName,
            'sector_code' => $this->sectorCode,
            'sector_name' => $this->sectorName,
            'leader_email' => $this->leaderEmail,
            'organization_resolution_status' => $this->organizationResolutionStatus,
            'event_type' => $this->eventType,
            'authority' => $this->authority,
            'source_system' => $this->sourceSystem,
            'title' => $this->title,
            'description' => $this->description,
            'starts_at' => $dateTimeFormatter->formatForEvent($this->startsAt, $this->timezone),
            'ends_at' => $dateTimeFormatter->formatForEvent($this->endsAt, $this->timezone),
            'timezone' => $this->timezone,
            'is_all_day' => $this->isAllDay,
            'status' => $this->status,
            'idempotency_key' => $this->idempotencyKey,
            'external_reference' => $this->externalReference,
            'metadata' => $this->metadata,
            'description_format' => $this->descriptionFormat,
            'response_requested' => $this->responseRequested,
            'allow_new_time_proposals' => $this->allowNewTimeProposals,
            'hide_attendees' => $this->hideAttendees,
            'importance' => $this->importance,
            'sensitivity' => $this->sensitivity,
            'show_as' => $this->showAs,
            'location' => $this->location,
            'locations' => $this->locations,
            'attendees' => $this->attendees,
            'is_online_meeting' => $this->isOnlineMeeting,
            'online_meeting_provider' => $this->onlineMeetingProvider,
            'online_meeting' => $this->onlineMeeting,
            'recurrence' => $this->recurrence,
            'response_status' => $this->responseStatus,
            'organizer' => $this->organizer,
            'is_organizer' => $this->isOrganizer,
            'publication' => $dateTimeFormatter->formatPublication($this->publication),
            'publication_diagnostics' => $dateTimeFormatter->formatPublication($this->publicationDiagnostics),
            'created_at' => $dateTimeFormatter->formatForApplication($this->createdAt),
            'updated_at' => $dateTimeFormatter->formatForApplication($this->updatedAt),
            'deleted_at' => $this->deletedAt !== null
                ? $dateTimeFormatter->formatForApplication($this->deletedAt)
                : null,
        ];
    }
}
