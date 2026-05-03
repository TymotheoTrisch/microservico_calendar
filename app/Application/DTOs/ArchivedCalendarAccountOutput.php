<?php

namespace App\Application\DTOs;

final readonly class ArchivedCalendarAccountOutput
{
    public function __construct(
        public string $calendarAccountId,
        public string $ownerEmail,
        public bool $syncEnabled,
        public string $status,
        public string $operation,
        public string $archivedAt,
    ) {
    }
}
