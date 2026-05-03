<?php

namespace App\Domain\Shared\Entities;

use DateTimeImmutable;

final readonly class SyncCheckpoint
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public string $id,
        public ?string $calendarAccountId,
        public string $provider,
        public string $checkpointKey,
        public ?string $checkpointToken,
        public ?DateTimeImmutable $syncedAt,
        public ?array $metadata,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
