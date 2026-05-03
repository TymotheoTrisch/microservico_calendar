<?php

namespace App\Application\Handlers;

use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\Contracts\SyncJobRepositoryInterface;
use App\Application\DTOs\SyncStatusOutput;

class GetSyncStatusHandler
{
    public function __construct(
        private readonly SyncJobRepositoryInterface $repository,
    ) {
    }

    public function handle(?CalendarEventQueryFilters $filters = null): SyncStatusOutput
    {
        return $this->repository->getSyncStatus($filters);
    }
}
