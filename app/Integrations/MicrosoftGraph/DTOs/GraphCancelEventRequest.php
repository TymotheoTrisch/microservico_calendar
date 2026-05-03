<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphCancelEventRequest
{
    public function __construct(
        public string $userId,
        public ?string $calendarId,
        public string $providerEventId,
        public ?string $comment,
        public string $sourceSystem,
    ) {
    }
}
