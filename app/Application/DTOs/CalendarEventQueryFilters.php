<?php

namespace App\Application\DTOs;

use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Enums\EventType;
use DateTimeImmutable;

final readonly class CalendarEventQueryFilters
{
    /**
     * @param  array<int, string>  $allowedSourceSystems
     * @param  array<int, string>  $allowedOwnerEmails
     * @param  array<int, string>  $allowedTeamCodes
     * @param  array<int, string>  $allowedSectorCodes
     */
    public function __construct(
        public ?string $sourceSystem = null,
        public ?EventType $eventType = null,
        public ?CalendarEventStatus $status = null,
        public ?string $calendarAccountId = null,
        public ?string $ownerEmail = null,
        public ?string $teamCode = null,
        public ?string $sectorCode = null,
        public ?DateTimeImmutable $startsAt = null,
        public ?DateTimeImmutable $endsAt = null,
        public array $allowedSourceSystems = [],
        public array $allowedOwnerEmails = [],
        public array $allowedTeamCodes = [],
        public array $allowedSectorCodes = [],
        public bool $forceEmpty = false,
    ) {
    }
}
