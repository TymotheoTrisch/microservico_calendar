<?php

namespace App\Domain\Shared\Entities;

use DateTimeImmutable;

final readonly class SyncJob
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function __construct(
        public string $id,
        public string $jobType,
        public ?string $sourceSystem,
        public string $status,
        public ?string $provider,
        public ?string $calendarAccountId,
        public ?DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $finishedAt,
        public ?string $checkpointToken,
        public int $processedCount,
        public int $failedCount,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?array $payload,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
