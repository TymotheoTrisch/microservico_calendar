<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphForwardEventRequest
{
    /**
     * @param  array<int, array<string, string|null>>  $recipients
     */
    public function __construct(
        public string $userId,
        public ?string $calendarId,
        public string $providerEventId,
        public ?string $comment,
        public array $recipients,
        public string $sourceSystem,
    ) {
    }
}
