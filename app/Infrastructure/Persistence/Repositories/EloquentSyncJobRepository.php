<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\SyncJobRepositoryInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\SyncStatusOutput;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Database\Eloquent\Builder;

class EloquentSyncJobRepository implements SyncJobRepositoryInterface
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
    ];

    public function __construct(private readonly OperationalDateTimeFormatter $dateTimeFormatter)
    {
    }

    public function getSyncStatus(?CalendarEventQueryFilters $filters = null): SyncStatusOutput
    {
        $accountIds = $this->accountIdsForFilters($filters);
        $pendingJobsQuery = SyncJobModel::query()->where('status', 'pending');
        $failedJobsQuery = SyncJobModel::query()->where('status', 'failed');
        $lastJobQuery = SyncJobModel::query()->orderByDesc('created_at');

        if ($accountIds !== null) {
            $pendingJobsQuery->whereIn('calendar_account_id', $accountIds);
            $failedJobsQuery->whereIn('calendar_account_id', $accountIds);
            $lastJobQuery->whereIn('calendar_account_id', $accountIds);
        }

        $pendingJobs = $pendingJobsQuery->count();
        $failedJobs = $failedJobsQuery->count();
        $lastJobModel = $lastJobQuery->first();

        return new SyncStatusOutput(
            pendingJobs: $pendingJobs,
            failedJobs: $failedJobs,
            lastJob: $lastJobModel !== null ? $this->mapLastJob($lastJobModel) : null,
            accountStatuses: $this->mapAccountStatuses($filters),
            reprocessableJobs: $this->mapReprocessableJobs($accountIds),
        );
    }

    public function hasMicrosoftGraphHistoryForEvent(string $eventId): bool
    {
        return SyncJobModel::query()
            ->where('provider', 'microsoft_graph')
            ->whereIn('job_type', $this->calendarGlobalGraphJobTypes)
            ->where(function ($query) use ($eventId): void {
                $query
                    ->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapLastJob(SyncJobModel $job): array
    {
        return [
            'id' => $job->id,
            'job_type' => $job->job_type,
            'source_system' => $job->source_system,
            'status' => $job->status,
            'provider' => $job->provider,
            'calendar_account_id' => $job->calendar_account_id,
            'started_at' => $this->formatDate($job->started_at),
            'finished_at' => $this->formatDate($job->finished_at),
            'checkpoint_token' => $job->checkpoint_token,
            'processed_count' => (int) $job->processed_count,
            'failed_count' => (int) $job->failed_count,
            'error_code' => $job->error_code,
            'error_message' => $job->error_message,
            'created_at' => $this->formatDate($job->created_at),
            'updated_at' => $this->formatDate($job->updated_at),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function mapAccountStatuses(?CalendarEventQueryFilters $filters = null): array
    {
        return $this->accountQueryForFilters($filters)
            ->orderBy('owner_email')
            ->get()
            ->map(function (CalendarAccountModel $account): array {
                $checkpoint = SyncCheckpointModel::query()
                    ->where('provider', 'microsoft_graph')
                    ->where('checkpoint_key', sprintf('calendar_account:%s', $account->id))
                    ->first();

                $lastSyncJob = SyncJobModel::query()
                    ->where('calendar_account_id', $account->id)
                    ->orderByDesc('created_at')
                    ->first();

                return [
                    'calendar_account_id' => $account->id,
                    'owner_email' => $account->owner_email,
                    'team_code' => $account->team_code,
                    'team_name' => $account->team_name,
                    'sector_code' => $account->sector_code,
                    'sector_name' => $account->sector_name,
                    'leader_email' => $account->leader_email,
                    'organization_resolution_status' => $account->organization_resolution_status,
                    'organization_resolution_source' => $account->organization_resolution_source,
                    'last_synced_at' => $this->formatDate($checkpoint?->synced_at),
                    'checkpoint_token' => $checkpoint?->checkpoint_token,
                    'last_job_status' => $lastSyncJob?->status,
                    'last_job_error_code' => $lastSyncJob?->error_code,
                    'last_job_error_message' => $lastSyncJob?->error_message,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function mapReprocessableJobs(?array $accountIds = null): array
    {
        $query = SyncJobModel::query()
            ->where('status', 'failed')
            ->orderByDesc('updated_at')
            ->limit(20);

        if ($accountIds !== null) {
            $query->whereIn('calendar_account_id', $accountIds);
        }

        return $query
            ->get()
            ->map(fn (SyncJobModel $job): array => [
                'id' => $job->id,
                'job_type' => $job->job_type,
                'calendar_account_id' => $job->calendar_account_id,
                'error_code' => $job->error_code,
                'error_message' => $job->error_message,
                'updated_at' => $this->formatDate($job->updated_at),
            ])
            ->all();
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }

    /**
     * @return array<int, string>|null
     */
    private function accountIdsForFilters(?CalendarEventQueryFilters $filters): ?array
    {
        if ($filters === null) {
            return null;
        }

        return $this->accountQueryForFilters($filters)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();
    }

    /**
     * @return Builder<CalendarAccountModel>
     */
    private function accountQueryForFilters(?CalendarEventQueryFilters $filters): Builder
    {
        $query = CalendarAccountModel::query()
            ->where('sync_enabled', true);

        if ($filters === null) {
            return $query;
        }

        if ($filters->forceEmpty) {
            $query->whereRaw('1 = 0');
        }

        if ($filters->calendarAccountId !== null) {
            $query->where('id', $filters->calendarAccountId);
        }

        if ($filters->ownerEmail !== null) {
            $query->where('owner_email', $filters->ownerEmail);
        }

        if ($filters->teamCode !== null) {
            $query->where('team_code', $filters->teamCode);
        }

        if ($filters->sectorCode !== null) {
            $query->where('sector_code', $filters->sectorCode);
        }

        if (
            $filters->allowedOwnerEmails !== []
            || $filters->allowedTeamCodes !== []
            || $filters->allowedSectorCodes !== []
        ) {
            $query->where(function ($query) use ($filters): void {
                if ($filters->allowedOwnerEmails !== []) {
                    $query->orWhereIn('owner_email', $filters->allowedOwnerEmails);
                }

                if ($filters->allowedTeamCodes !== []) {
                    $query->orWhereIn('team_code', $filters->allowedTeamCodes);
                }

                if ($filters->allowedSectorCodes !== []) {
                    $query->orWhereIn('sector_code', $filters->allowedSectorCodes);
                }
            });
        }

        return $query;
    }
}
