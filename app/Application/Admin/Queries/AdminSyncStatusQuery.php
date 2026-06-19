<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Support\AdminOperationsPaginator;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdminSyncStatusQuery extends AdminOperationsQuerySupport
{
    public function summary(): array
    {
        if (! $this->hasTable('sync_jobs')) {
            return [
                'pending_jobs' => 0,
                'failed_jobs' => 0,
                'last_job' => null,
                'reprocessable_jobs' => [],
            ];
        }

        $jobs = $this->jobsBaseQuery([]);

        return [
            'pending_jobs' => (clone $jobs)->whereIn('status', ['pending', 'processing', 'queued', 'running'])->count(),
            'failed_jobs' => $this->currentFailedSyncAccountsQuery()->count(),
            'last_job' => $this->mapSyncJob(
                (clone $jobs)->select($this->syncJobListColumns())->where('status', '!=', 'superseded')->orderByDesc('updated_at')->orderByDesc('created_at')->first(),
                false,
            ),
            'reprocessable_jobs' => $this->currentFailedSyncJobs([], 20),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function accounts(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $query = $this->syncStatusAccountsBaseQuery($filters)->with('accessProfile');
        $summary = $this->syncStatusAccountsSummary(clone $query, $filters);
        $total = (clone $query)->count();
        $accounts = $query->forPage($page, $perPage)->get();
        $accountIds = $accounts->pluck('id')->map(static fn ($id): string => (string) $id)->values()->all();
        $latestJobs = $this->latestJobsByAccount($accountIds);
        $checkpoints = $this->latestCheckpointsByAccount($accountIds);

        return [
            'items' => $accounts->map(fn (CalendarAccountModel $account): array => $this->mapSyncStatusAccount(
                $account,
                $latestJobs[(string) $account->getAttribute('id')] ?? null,
                $checkpoints[(string) $account->getAttribute('id')] ?? null,
            ))->values()->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
            'summary' => $summary,
            'filter_options' => $this->syncStatusFilterOptions(),
            'reprocessable_jobs' => $this->currentFailedSyncJobs($filters, 20),
        ];
    }
}
