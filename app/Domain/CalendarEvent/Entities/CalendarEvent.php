<?php

namespace App\Domain\CalendarEvent\Entities;

use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Enums\EventAuthority;
use App\Domain\CalendarEvent\Enums\EventType;
use DateTimeImmutable;

final readonly class CalendarEvent
{
    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $attendees
     */
    public function __construct(
        public string $id,
        public ?string $calendarAccountId,
        public ?string $ownerEmail,
        public ?string $teamCode,
        public ?string $teamName,
        public ?string $sectorCode,
        public ?string $sectorName,
        public ?string $leaderEmail,
        public ?string $organizationResolutionStatus,
        public EventType $eventType,
        public EventAuthority $authority,
        public string $sourceSystem,
        public string $title,
        public ?string $description,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public string $timezone,
        public bool $isAllDay,
        public CalendarEventStatus $status,
        public ?string $idempotencyKey,
        public ?string $externalReference,
        public ?array $metadata,
        public ?array $location,
        public ?array $attendees,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $deletedAt,
    ) {
    }
}
