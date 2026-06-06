<?php

namespace App\Application\Auth\DTOs;

use Carbon\CarbonImmutable;

final readonly class ServiceCredentialPlaintext
{
    public function __construct(
        public string $credentialId,
        public string $clientSecret,
        public string $secretHint,
        public string $consumerId,
        public ?CarbonImmutable $expiresAt,
    ) {}
}
