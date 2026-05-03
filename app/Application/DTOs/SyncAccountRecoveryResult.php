<?php

namespace App\Application\DTOs;

final readonly class SyncAccountRecoveryResult
{
    /**
     * @param  array<int, string>  $failedSyncJobIds
     * @param  array<int, string>  $activeSyncJobIds
     * @param  array<int, string>  $rateLimitIdentifiersCleared
     */
    public function __construct(
        public string $calendarAccountId,
        public string $ownerEmail,
        public string $operation,
        public bool $force,
        public int $minAgeSeconds,
        public int $rateLimitBucketsCleared,
        public array $rateLimitIdentifiersCleared,
        public int $activeSyncJobsMarkedFailed,
        public array $failedSyncJobIds,
        public int $activeSyncJobsRemaining,
        public array $activeSyncJobIds,
    ) {
    }
}
