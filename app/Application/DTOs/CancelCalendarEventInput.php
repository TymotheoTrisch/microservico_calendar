<?php

namespace App\Application\DTOs;

final readonly class CancelCalendarEventInput
{
    public function __construct(
        public ?string $comment,
        public ?string $ownerEmail = null,
    ) {
    }
}
