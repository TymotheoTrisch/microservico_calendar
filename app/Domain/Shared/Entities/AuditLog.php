<?php

namespace App\Domain\Shared\Entities;

use DateTimeImmutable;

final readonly class AuditLog
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public string $id,
        public ?string $requestId,
        public ?string $correlationId,
        public ?string $sourceSystem,
        public string $operationType,
        public string $entityType,
        public ?string $entityId,
        public ?string $provider,
        public string $status,
        public ?int $durationMs,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?array $metadata,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
