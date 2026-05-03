<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphDeltaEventsRequest
{
    public function __construct(
        public string $userId,
        public ?string $calendarId,
        public string $sourceSystem,
        public ?string $startDateTime = null,
        public ?string $endDateTime = null,
        public ?string $checkpointToken = null,
        public int $top = 50,
    ) {
    }
}
