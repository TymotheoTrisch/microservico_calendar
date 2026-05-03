<?php

namespace App\Application\DTOs;

final readonly class RespondToCalendarEventInput
{
    /**
     * @param  array<string, string>|null  $proposedNewTime
     */
    public function __construct(
        public string $action,
        public ?string $comment,
        public bool $sendResponse = true,
        public ?array $proposedNewTime = null,
        public ?string $ownerEmail = null,
    ) {
    }
}
