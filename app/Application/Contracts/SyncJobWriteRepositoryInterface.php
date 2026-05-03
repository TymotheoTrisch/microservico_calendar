<?php

namespace App\Application\Contracts;

use App\Domain\Shared\Entities\SyncJob;

interface SyncJobWriteRepositoryInterface
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function createPending(
        string $jobType,
        string $sourceSystem,
        string $provider,
        ?array $payload = null,
        ?string $calendarAccountId = null,
    ): SyncJob;

    public function findById(string $syncJobId): ?SyncJob;

    public function findActiveByTypeAndCalendarAccount(string $jobType, string $calendarAccountId): ?SyncJob;

    /**
     * @param  array<int, string>  $jobTypes
     * @return array<int, SyncJob>
     */
    public function findActiveByTypesAndCalendarAccount(array $jobTypes, string $calendarAccountId): array;

    public function markProcessing(string $syncJobId): void;

    public function markCompleted(string $syncJobId, int $processedCount = 1, ?string $checkpointToken = null): void;

    public function markFailed(string $syncJobId, string $errorCode, string $errorMessage, int $failedCount = 1): void;
}
