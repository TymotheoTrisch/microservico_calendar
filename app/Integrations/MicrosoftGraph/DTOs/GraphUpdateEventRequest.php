<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphUpdateEventRequest
{
    /**
     * @param  array<int, string>|null  $categories
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $locations
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @param  array<string, mixed>|null  $recurrence
     */
    public function __construct(
        public string $userId,
        public ?string $calendarId,
        public string $providerEventId,
        public string $subject,
        public ?string $body,
        public ?array $categories,
        public string $startDate,
        public string $endDate,
        public string $timeZone,
        public bool $isAllDay,
        public ?array $location,
        public ?array $attendees,
        public string $sourceSystem,
        public string $descriptionFormat = 'text',
        public bool $responseRequested = true,
        public bool $allowNewTimeProposals = true,
        public bool $hideAttendees = false,
        public string $importance = 'normal',
        public string $sensitivity = 'normal',
        public string $showAs = 'busy',
        public ?array $locations = null,
        public bool $isOnlineMeeting = false,
        public string $onlineMeetingProvider = 'unknown',
        public ?array $recurrence = null,
    ) {
    }
}
