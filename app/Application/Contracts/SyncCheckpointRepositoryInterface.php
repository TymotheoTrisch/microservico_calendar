<?php

namespace App\Application\Contracts;

use App\Domain\Shared\Entities\SyncCheckpoint;
use DateTimeImmutable;

interface SyncCheckpointRepositoryInterface
{
    public function findByProviderAndKey(string $provider, string $checkpointKey): ?SyncCheckpoint;

    public function invalidate(
        string $provider,
        string $checkpointKey,
        ?string $calendarAccountId,
        string $reason,
        ?array $metadata = null,
    ): SyncCheckpoint;

    public function upsert(
        string $provider,
        string $checkpointKey,
        ?string $calendarAccountId,
        ?string $checkpointToken,
        ?DateTimeImmutable $syncedAt,
        ?array $metadata = null,
    ): SyncCheckpoint;
}
