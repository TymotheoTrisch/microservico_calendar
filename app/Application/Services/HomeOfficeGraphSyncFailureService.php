<?php

namespace App\Application\Services;

use Throwable;

class HomeOfficeGraphSyncFailureService
{
    public function __construct(
        private readonly GraphEventSyncFailureService $graphEventSyncFailureService,
    ) {
    }

    public function recordFailure(
        string $syncJobId,
        string $eventId,
        string $sourceSystem,
        string $operationType,
        Throwable $throwable,
    ): void {
        $this->graphEventSyncFailureService->recordFailure(
            syncJobId: $syncJobId,
            eventId: $eventId,
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            throwable: $throwable,
        );
    }
}
