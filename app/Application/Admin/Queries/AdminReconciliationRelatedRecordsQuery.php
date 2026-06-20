<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\SyncJobModel;
use DateTimeInterface;

final readonly class AdminReconciliationRelatedRecordsQuery
{
    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, SyncJobModel>
     */
    public function latestJobsByEventId(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }

        return collect([
            ...$this->jobsMatchingPayload('payload->event_id', $eventIds),
            ...$this->jobsMatchingPayload('payload->calendar_event_id', $eventIds),
        ])
            ->unique(fn (SyncJobModel $job): string => (string) $job->getAttribute('id'))
            ->sort($this->latestJobSorter())
            ->unique(function (SyncJobModel $job): string {
                $payload = $job->getAttribute('payload');

                return is_array($payload)
                    ? (string) ($payload['event_id'] ?? $payload['calendar_event_id'] ?? $job->getAttribute('id'))
                    : (string) $job->getAttribute('id');
            })
            ->mapWithKeys(function (SyncJobModel $job): array {
                $payload = $job->getAttribute('payload');
                $eventId = is_array($payload)
                    ? (string) ($payload['event_id'] ?? $payload['calendar_event_id'] ?? '')
                    : '';

                return $eventId !== '' ? [$eventId => $job] : [];
            })
            ->all();
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<int, SyncJobModel>
     */
    private function jobsMatchingPayload(string $column, array $eventIds): array
    {
        return SyncJobModel::query()
            ->where('status', '!=', 'superseded')
            ->whereIn($column, $eventIds)
            ->orderByRaw('coalesce(finished_at, started_at, created_at, updated_at) desc')
            ->orderByDesc('created_at')
            ->get()
            ->all();
    }

    /**
     * @return callable(SyncJobModel, SyncJobModel): int
     */
    private function latestJobSorter(): callable
    {
        return function (SyncJobModel $left, SyncJobModel $right): int {
            $leftValue = $this->coalescedJobTimestamp($left);
            $rightValue = $this->coalescedJobTimestamp($right);

            if ($leftValue !== $rightValue) {
                return $rightValue <=> $leftValue;
            }

            return $this->sortableTimestamp($right->getAttribute('created_at'))
                <=> $this->sortableTimestamp($left->getAttribute('created_at'));
        };
    }

    private function coalescedJobTimestamp(SyncJobModel $job): float
    {
        foreach (['finished_at', 'started_at', 'created_at', 'updated_at'] as $column) {
            $value = $this->sortableTimestamp($job->getAttribute($column));

            if ($value > 0.0) {
                return $value;
            }
        }

        return 0.0;
    }

    private function sortableTimestamp(mixed $value): float
    {
        if ($value instanceof DateTimeInterface) {
            return (float) $value->format('U.u');
        }

        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) (strtotime((string) $value) ?: 0);
    }
}
