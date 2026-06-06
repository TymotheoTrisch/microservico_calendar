<?php

namespace App\Application\Auth\DTOs;

final readonly class EntraUserClaims
{
    /**
     * @param  array<string, mixed>  $rawClaims
     */
    public function __construct(
        public string $objectId,
        public string $tenantId,
        public string $email,
        public string $name,
        public array $rawClaims,
    ) {}
}
