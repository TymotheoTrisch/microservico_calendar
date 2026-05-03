<?php

namespace App\Application\DTOs;

final readonly class EntraUserGroup
{
    public function __construct(
        public string $id,
        public string $displayName,
        public ?string $mail = null,
        public ?bool $securityEnabled = null,
    ) {
    }
}
