<?php

namespace App\Application\Services;

class GraphSyncTelemetryFactory
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function syncMetadata(
        string $syncJobId,
        ?string $checkpointToken,
        ?string $latestToken,
        bool $hasCheckpoint,
        bool $initialWindowApplied,
        ?string $startDateTime,
        ?string $endDateTime,
        int $pageCount,
        int $deltaItemCount,
        int $hydrationGetCount,
        array $extra = [],
    ): array {
        return array_replace([
            'sync_job_id' => $syncJobId,
            'has_checkpoint' => $hasCheckpoint,
            'checkpoint_token_present' => $checkpointToken !== null && $checkpointToken !== '',
            'latest_token_present' => $latestToken !== null && $latestToken !== '',
            'initial_window_applied' => $initialWindowApplied,
            'initial_window_start' => $startDateTime,
            'initial_window_end' => $endDateTime,
            'pages_processed' => $pageCount,
            'delta_items_seen' => $deltaItemCount,
            'hydration_gets' => $hydrationGetCount,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function rangeMetadata(
        string $syncJobId,
        string $startsAt,
        string $endsAt,
        int $rangeItemCount,
        int $hydrationGetCount,
        array $extra = [],
    ): array {
        return array_replace([
            'sync_job_id' => $syncJobId,
            'range_start' => $startsAt,
            'range_end' => $endsAt,
            'range_items_seen' => $rangeItemCount,
            'hydration_gets' => $hydrationGetCount,
            'checkpoint_advanced' => false,
        ], $extra);
    }
}
