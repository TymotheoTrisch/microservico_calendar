<?php

namespace App\Application\Auth\DTOs;

use Carbon\CarbonImmutable;

final readonly class AuthSession
{
    public function __construct(
        public string $id,
        public string $plainToken,
        public string $tokenHash,
        public string $subjectType,
        public ?string $subjectId,
        public ?string $apiConsumerId,
        public ?string $calendarAccountId,
        public ?string $sourceSystem,
        public string $authMode,
        public CarbonImmutable $issuedAt,
        public CarbonImmutable $expiresAt,
        public ?CarbonImmutable $refreshExpiresAt,
        public string $sessionChainId,
        public ?string $parentSessionId,
        public CarbonImmutable $absoluteExpiresAt,
    ) {}
}
