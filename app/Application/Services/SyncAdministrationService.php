<?php

namespace App\Application\Services;

use App\Application\DTOs\SyncAccountRecoveryResult;
use App\Application\DTOs\SyncOperationAccepted;

class SyncAdministrationService
{
    public function __construct(
        private readonly SyncJobRequestService $jobRequestService,
        private readonly SyncRecoveryService $recoveryService,
    ) {
    }

    public function requestFullSync(
        string $calendarAccountReference,
        string $sourceSystem,
        bool $authorize = true,
    ): SyncOperationAccepted
    {
        return $this->jobRequestService->requestFullSync($calendarAccountReference, $sourceSystem, $authorize);
    }

    public function requestIncrementalSync(string $calendarAccountReference, string $sourceSystem): SyncOperationAccepted
    {
        return $this->jobRequestService->requestIncrementalSync($calendarAccountReference, $sourceSystem);
    }

    public function requestRangeSync(
        string $calendarAccountReference,
        string $sourceSystem,
        string $startsAt,
        string $endsAt,
    ): SyncOperationAccepted {
        return $this->jobRequestService->requestRangeSync($calendarAccountReference, $sourceSystem, $startsAt, $endsAt);
    }

    public function requestReprocess(string $syncJobId, string $sourceSystem): SyncOperationAccepted
    {
        return $this->jobRequestService->requestReprocess($syncJobId, $sourceSystem);
    }

    public function requestIncrementalSyncForAll(string $sourceSystem): int
    {
        return $this->jobRequestService->requestIncrementalSyncForAll($sourceSystem);
    }

    public function recoverAccountSync(
        string $calendarAccountReference,
        string $sourceSystem,
        bool $clearRateLimit = true,
        bool $failActiveJobs = true,
        bool $force = false,
        ?int $minAgeSeconds = null,
    ): SyncAccountRecoveryResult {
        return $this->recoveryService->recoverAccountSync(
            calendarAccountReference: $calendarAccountReference,
            sourceSystem: $sourceSystem,
            clearRateLimit: $clearRateLimit,
            failActiveJobs: $failActiveJobs,
            force: $force,
            minAgeSeconds: $minAgeSeconds,
        );
    }
}
