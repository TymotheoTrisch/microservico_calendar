<?php

namespace App\Application\DTOs;

final readonly class ConsumerConfigDefinition
{
    /**
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $allowedIps
     * @param  array<int, string>  $allowedCidrs
     * @param  array<string, bool>  $capabilities
     */
    public function __construct(
        public string $consumerId,
        public string $displayName,
        public string $entraAppId,
        public string $sourceSystem,
        public bool $enabled,
        public bool $allowAllAccounts,
        public ?string $description,
        public array $scopes,
        public array $operations,
        public array $ownerEmailGrants,
        public array $teamCodeGrants,
        public array $sectorCodeGrants,
        public array $eventSourceGrants,
        public array $allowedIps,
        public array $allowedCidrs,
        public array $capabilities,
    ) {
    }
}
