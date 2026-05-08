<?php

namespace App\Application\Admin\DTOs;

final readonly class AdminEntraJwtClaims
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
    ) {
    }
}
