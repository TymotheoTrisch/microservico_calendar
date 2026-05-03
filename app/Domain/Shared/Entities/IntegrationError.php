<?php

namespace App\Domain\Shared\Entities;

use DateTimeImmutable;

final readonly class IntegrationError
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function __construct(
        public string $id,
        public string $provider,
        public string $operationType,
        public ?string $entityType,
        public ?string $entityId,
        public ?string $sourceSystem,
        public string $errorCode,
        public string $errorMessage,
        public ?array $payload,
        public bool $retryable,
        public DateTimeImmutable $occurredAt,
        public ?DateTimeImmutable $resolvedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
