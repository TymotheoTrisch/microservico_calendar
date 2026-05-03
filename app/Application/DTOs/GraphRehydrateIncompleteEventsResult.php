<?php

namespace App\Application\DTOs;

final readonly class GraphRehydrateIncompleteEventsResult
{
    /**
     * @param  array<int, string>  $changedEventIds
     * @param  array<int, string>  $ignoredEventIds
     * @param  array<int, array{event_id: string, error: string}>  $failures
     */
    public function __construct(
        public int $scanned,
        public int $candidates,
        public int $changed,
        public int $ignored,
        public int $failed,
        public array $changedEventIds,
        public array $ignoredEventIds,
        public array $failures,
        public bool $dryRun,
    ) {
    }
}
