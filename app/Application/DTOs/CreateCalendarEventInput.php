<?php

namespace App\Application\DTOs;

use App\Domain\CalendarEvent\Enums\EventType;
use DateTimeImmutable;

final readonly class CreateCalendarEventInput
{
    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $locations
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @param  array<string, mixed>|null  $recurrence
     */
    public function __construct(
        public ?string $calendarAccountId,
        public ?string $ownerEmail,
        public ?OrganizationContextInput $organization,
        public EventType $eventType,
        public string $title,
        public ?string $description,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public string $timezone,
        public bool $isAllDay,
        public ?string $idempotencyKey,
        public ?string $externalReference,
        public ?array $metadata,
        public string $descriptionFormat = 'text',
        public bool $responseRequested = true,
        public bool $allowNewTimeProposals = true,
        public bool $hideAttendees = false,
        public string $importance = 'normal',
        public string $sensitivity = 'normal',
        public string $showAs = 'busy',
        public ?array $location = null,
        public ?array $locations = null,
        public ?array $attendees = null,
        public bool $isOnlineMeeting = false,
        public string $onlineMeetingProvider = 'unknown',
        public ?array $recurrence = null,
    ) {
    }
}
