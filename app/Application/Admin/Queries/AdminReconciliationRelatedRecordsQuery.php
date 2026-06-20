<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;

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

        return SyncJobModel::query()
            ->where(function (Builder $query) use ($eventIds): void {
                $query->whereIn('payload->event_id', $eventIds)
                    ->orWhereIn('payload->calendar_event_id', $eventIds);
            })
            ->orderByRaw('coalesce(finished_at, started_at, created_at, updated_at) desc')
            ->orderByDesc('created_at')
            ->get()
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
}
