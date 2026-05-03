<?php

namespace App\Application\Contracts;

use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\SyncStatusOutput;

interface SyncJobRepositoryInterface
{
    public function getSyncStatus(?CalendarEventQueryFilters $filters = null): SyncStatusOutput;

    public function hasMicrosoftGraphHistoryForEvent(string $eventId): bool;
}
