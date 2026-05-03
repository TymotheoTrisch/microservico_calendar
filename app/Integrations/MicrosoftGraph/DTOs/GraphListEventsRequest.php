<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphListEventsRequest
{
    public function __construct(
        public string $userId,
        public ?string $calendarId,
        public string $startDateTime,
        public string $endDateTime,
        public string $sourceSystem,
        public int $top = 50,
    ) {
    }
}
