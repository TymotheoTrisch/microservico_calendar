<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphRespondToEventRequest
{
    /**
     * @param  array<string, string>|null  $proposedNewTime
     */
    public function __construct(
        public string $userId,
        public ?string $calendarId,
        public string $providerEventId,
        public string $action,
        public ?string $comment,
        public bool $sendResponse,
        public ?array $proposedNewTime,
        public string $sourceSystem,
    ) {
    }
}
