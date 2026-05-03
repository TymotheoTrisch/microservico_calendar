<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphEventResponse
{
    /**
     * @param  array<int, string>|null  $categories
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $locations
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @param  array<string, mixed>|null  $onlineMeeting
     * @param  array<string, mixed>|null  $recurrence
     * @param  array<string, mixed>|null  $responseStatus
     * @param  array<string, mixed>|null  $organizer
     */
    public function __construct(
        public string $providerEventId,
        public ?string $etag = null,
        public ?string $webLink = null,
        public ?string $subject = null,
        public ?string $body = null,
        public ?string $descriptionFormat = null,
        public ?string $startsAt = null,
        public ?string $endsAt = null,
        public ?string $timezone = null,
        public bool $isAllDay = false,
        public bool $isDeleted = false,
        public ?array $categories = null,
        public bool $responseRequested = true,
        public bool $allowNewTimeProposals = true,
        public bool $hideAttendees = false,
        public ?string $importance = null,
        public ?string $sensitivity = null,
        public ?string $showAs = null,
        public ?array $location = null,
        public ?array $locations = null,
        public ?array $attendees = null,
        public bool $isOnlineMeeting = false,
        public ?string $onlineMeetingProvider = null,
        public ?array $onlineMeeting = null,
        public ?array $recurrence = null,
        public ?array $responseStatus = null,
        public ?array $organizer = null,
        public ?bool $isOrganizer = null,
        public ?string $graphStartTimezone = null,
        public ?string $graphEndTimezone = null,
        public ?string $originalStartTimezone = null,
        public ?string $originalEndTimezone = null,
        public ?string $timezoneResolution = null,
    ) {
    }
}
