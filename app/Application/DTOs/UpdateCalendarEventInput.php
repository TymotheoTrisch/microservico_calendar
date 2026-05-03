<?php

namespace App\Application\DTOs;

use App\Domain\CalendarEvent\Enums\EventType;
use DateTimeImmutable;

final readonly class UpdateCalendarEventInput
{
    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $locations
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @param  array<string, mixed>|null  $recurrence
     * @param  array<int, string>  $providedFields
     */
    public function __construct(
        public ?EventType $eventType,
        public ?string $title,
        public ?string $description,
        public ?DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
        public ?string $timezone,
        public ?bool $isAllDay,
        public ?string $externalReference,
        public ?array $metadata,
        public ?string $descriptionFormat = null,
        public ?bool $responseRequested = null,
        public ?bool $allowNewTimeProposals = null,
        public ?bool $hideAttendees = null,
        public ?string $importance = null,
        public ?string $sensitivity = null,
        public ?string $showAs = null,
        public ?array $location = null,
        public ?array $locations = null,
        public ?array $attendees = null,
        public ?bool $isOnlineMeeting = null,
        public ?string $onlineMeetingProvider = null,
        public ?array $recurrence = null,
        public ?OrganizationContextInput $organization = null,
        public array $providedFields = [],
    ) {
    }

    public function has(string $field): bool
    {
        return in_array($field, $this->providedFields, true);
    }
}
