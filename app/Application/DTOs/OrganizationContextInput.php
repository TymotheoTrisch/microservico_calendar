<?php

namespace App\Application\DTOs;

final readonly class OrganizationContextInput
{
    /**
     * @param  array<string, mixed>|null  $externalIdentifiers
     */
    public function __construct(
        public ?string $teamCode,
        public ?string $teamName,
        public ?string $sectorCode,
        public ?string $sectorName,
        public ?string $leaderEmail,
        public ?array $externalIdentifiers,
    ) {
    }
}
