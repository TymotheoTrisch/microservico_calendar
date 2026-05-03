<?php

namespace App\Application\DTOs;

final readonly class AuthenticatedConsumer
{
    /**
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $signingSecrets
     * @param  array<int, string>  $allowedIps
     * @param  array<int, string>  $allowedCidrs
     * @param  array<string, bool>  $capabilities
     */
    public function __construct(
        public string $consumerId,
        public string $sourceSystem,
        public array $scopes = ['*'],
        public array $signingSecrets = [],
        public array $allowedIps = [],
        public array $allowedCidrs = [],
        public array $capabilities = [],
        public ConsumerResourcePolicy $resourcePolicy = new ConsumerResourcePolicy(),
        public ?string $entraAppId = null,
    ) {
    }

    public function can(string $capability): bool
    {
        return $this->capabilities[$capability] ?? false;
    }
}
