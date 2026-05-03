<?php

namespace App\Application\DTOs;

final readonly class SyncStatusOutput
{
    /**
     * @param  array<string, mixed>|null  $lastJob
     * @param  array<int, array<string, mixed>>  $accountStatuses
     * @param  array<int, array<string, mixed>>  $reprocessableJobs
     */
    public function __construct(
        public int $pendingJobs,
        public int $failedJobs,
        public ?array $lastJob,
        public array $accountStatuses = [],
        public array $reprocessableJobs = [],
    ) {
    }
}
