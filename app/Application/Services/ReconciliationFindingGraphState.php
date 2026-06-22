<?php

namespace App\Application\Services;

use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ReconciliationFindingGraphState
{
    /**
     * @var array<int, string>
     */
    private array $calendarGlobalGraphJobTypes = [
        'graph_calendar_global_create',
        'graph_calendar_global_update',
        'graph_calendar_global_delete',
        'graph_calendar_global_respond',
        'graph_calendar_global_cancel',
        'graph_calendar_global_forward',
        'admin_event_rehydrate',
    ];

    public function eventLink(string $eventId): ?EventLinkModel
    {
        return EventLinkModel::query()
            ->where('calendar_event_id', $eventId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();
    }

    /**
     * @return Collection<int, SyncJobModel>
     */
    public function syncJobs(string $eventId): Collection
    {
        return SyncJobModel::query()
            ->where('provider', 'microsoft_graph')
            ->whereIn('job_type', $this->calendarGlobalGraphJobTypes)
            ->where(function (Builder $query) use ($eventId): void {
                $query->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->orderByRaw('coalesce(finished_at, started_at, created_at, updated_at) desc')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @param  Collection<int, SyncJobModel>  $jobs
     */
    public function currentFailedOperationJob(CalendarEventModel $event, ?EventLinkModel $eventLink, Collection $jobs): ?SyncJobModel
    {
        $latestJob = $jobs->first();

        if (! $latestJob instanceof SyncJobModel || ! in_array((string) $latestJob->getAttribute('status'), ['failed', 'permanent_error'], true)) {
            return null;
        }

        if ($this->graphDeletionCompleted($event, $eventLink, $jobs) && (string) $latestJob->getAttribute('job_type') !== 'graph_calendar_global_delete') {
            return null;
        }

        return $latestJob;
    }

    /**
     * @param  Collection<int, SyncJobModel>  $jobs
     */
    public function graphDeletionCompleted(CalendarEventModel $event, ?EventLinkModel $eventLink, Collection $jobs): bool
    {
        if (empty($event->getAttribute('deleted_at'))) {
            return false;
        }

        if (! $eventLink instanceof EventLinkModel || (string) $eventLink->getAttribute('link_status') !== 'deleted') {
            return false;
        }

        return $jobs->contains(
            fn (SyncJobModel $job): bool => (string) $job->getAttribute('job_type') === 'graph_calendar_global_delete'
                && (string) $job->getAttribute('status') === 'completed',
        );
    }

    public function lastAccountSyncJob(CalendarEventModel $event): ?SyncJobModel
    {
        $accountId = $event->getAttribute('calendar_account_id');

        if (! is_string($accountId) || $accountId === '') {
            return null;
        }

        return SyncJobModel::query()
            ->where('calendar_account_id', $accountId)
            ->whereIn('job_type', ['sync_full_account', 'sync_incremental_account', 'sync_range_account'])
            ->where('status', '!=', 'superseded')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    public function syncCheckpointMissing(CalendarEventModel $event): bool
    {
        $accountId = $event->getAttribute('calendar_account_id');

        if (! is_string($accountId) || $accountId === '') {
            return false;
        }

        return ! SyncCheckpointModel::query()
            ->where('calendar_account_id', $accountId)
            ->where('provider', 'microsoft_graph')
            ->exists();
    }

    public function hasNoActiveAccountSyncJob(string $accountId): bool
    {
        if ($accountId === '') {
            return false;
        }

        return ! SyncJobModel::query()
            ->where('calendar_account_id', $accountId)
            ->whereIn('job_type', ['sync_full_account', 'sync_incremental_account', 'sync_range_account'])
            ->whereIn('status', ['pending', 'processing'])
            ->exists();
    }

    public function eventHasRangeSyncContext(CalendarEventModel $event): bool
    {
        return is_string($event->getAttribute('calendar_account_id'))
            && $event->getAttribute('calendar_account_id') !== ''
            && $event->getAttribute('starts_at') instanceof DateTimeInterface
            && $event->getAttribute('ends_at') instanceof DateTimeInterface;
    }

    public function isStale(SyncJobModel $job): bool
    {
        $threshold = max(60, (int) config('services.sync.stale_job_seconds', 300));
        $reference = $job->getAttribute('started_at') ?? $job->getAttribute('updated_at') ?? $job->getAttribute('created_at');

        return $reference instanceof DateTimeInterface && $reference->getTimestamp() <= now()->subSeconds($threshold)->getTimestamp();
    }
}
