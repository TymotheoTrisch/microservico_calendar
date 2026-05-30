<?php

namespace App\Application\Services;

use App\Application\Contracts\SyncCheckpointRepositoryInterface;
use App\Domain\Shared\Entities\SyncCheckpoint;
use DateTimeImmutable;

class SyncCheckpointLifecycleService
{
    public function __construct(
        private readonly SyncCheckpointRepositoryInterface $repository,
    ) {
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function advance(
        string $provider,
        string $checkpointKey,
        ?string $calendarAccountId,
        ?string $checkpointToken,
        ?array $metadata = null,
    ): SyncCheckpoint {
        return $this->repository->upsert(
            provider: $provider,
            checkpointKey: $checkpointKey,
            calendarAccountId: $calendarAccountId,
            checkpointToken: $checkpointToken,
            syncedAt: new DateTimeImmutable(),
            metadata: $metadata,
        );
    }

    public function get(string $provider, string $checkpointKey): ?SyncCheckpoint
    {
        return $this->repository->findByProviderAndKey($provider, $checkpointKey);
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function invalidate(
        string $provider,
        string $checkpointKey,
        ?string $calendarAccountId,
        string $reason,
        ?array $metadata = null,
    ): SyncCheckpoint {
        return $this->repository->invalidate($provider, $checkpointKey, $calendarAccountId, $reason, $metadata);
    }
}
