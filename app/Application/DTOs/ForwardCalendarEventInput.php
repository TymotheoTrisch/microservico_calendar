<?php

namespace App\Application\DTOs;

final readonly class ForwardCalendarEventInput
{
    /**
     * @param  array<int, array<string, string|null>>  $recipients
     */
    public function __construct(
        public ?string $comment,
        public array $recipients,
        public ?string $ownerEmail = null,
    ) {
    }
}
