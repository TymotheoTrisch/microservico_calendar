<?php

namespace App\Domain\CalendarEvent\Entities;

use DateTimeImmutable;

final readonly class EventLink
{
    public function __construct(
        public string $id,
        public string $calendarEventId,
        public string $provider,
        public string $providerEventId,
        public string $linkStatus,
        public ?DateTimeImmutable $lastSyncedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
