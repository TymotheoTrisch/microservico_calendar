<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class AdminSyncStatusStateQuery
{
    public function __construct(
        private AdminCalendarAccessService $calendarAccess,
    ) {
    }

    public function applySyncStateFilter(Builder $query, string $state): Builder
    {
        return match ($state) {
            'ok' => $this->applyNoCurrentSyncAttentionCondition($query),
            'attention' => $this->applyCurrentSyncAttentionCondition($query),
            'failed' => $this->applyCurrentSyncFailureCondition($query),
            'resync' => $query->where('requires_resync', true),
            default => $query,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function summary(Builder $query, array $filters): array
    {
        unset($filters);

        if (DB::connection()->getDriverName() === 'pgsql') {
            return $this->postgresSummary($query);
        }

        return $this->correlatedSummary($query);
    }

    /**
     * @return array<string, int>
     */
    private function postgresSummary(Builder $query): array
    {
        $base = (clone $query)
            ->reorder()
            ->select([
                'calendar_accounts.id',
                'calendar_accounts.sync_enabled',
                'calendar_accounts.requires_resync',
                'calendar_accounts.checkpoint_status',
                'calendar_accounts.last_sync_error_code',
                'calendar_accounts.last_sync_error_message',
            ]);

        $row = DB::selectOne(
            <<<'SQL'
select count(*) as total,
       sum(case when latest_job.status in ('failed', 'permanent_error')
                    or (latest_job.status is null
                        and (account_summary.last_sync_error_code is not null
                             or account_summary.last_sync_error_message is not null))
                then 1 else 0 end) as failed,
       sum(case when account_summary.sync_enabled = true
                    and (account_summary.requires_resync = true
                         or account_summary.checkpoint_status in ('expired', 'reset', 'invalid_account', 'failed')
                         or latest_job.status in ('failed', 'permanent_error')
                         or (latest_job.status is null
                             and (account_summary.last_sync_error_code is not null
                                  or account_summary.last_sync_error_message is not null)))
                then 1 else 0 end) as attention,
       sum(case when latest_job.status in ('pending', 'processing', 'queued', 'running')
                then 1 else 0 end) as pending
from (
SQL
            .$base->toBase()->toSql().
            <<<'SQL'
) account_summary
left join lateral (
    select status
    from sync_jobs
    where sync_jobs.calendar_account_id = account_summary.id
      and sync_jobs.status <> 'superseded'
    order by updated_at desc, created_at desc
    limit 1
) latest_job on true
SQL,
            $base->getBindings(),
        );

        return $this->formatSummaryRow($row);
    }

    /**
     * @return array<string, int>
     */
    private function correlatedSummary(Builder $query): array
    {
        $latestJobStatusSql = $this->latestJobStatusSql();
        $currentFailureSql = $this->currentSyncFailureSql();
        $summary = (clone $query)
            ->reorder()
            ->selectRaw(
                'count(*) as total, '.
                'sum(case when '.$currentFailureSql.' then 1 else 0 end) as failed, '.
                'sum(case when sync_enabled = true and (requires_resync = true or checkpoint_status in (?, ?, ?, ?) or '.$currentFailureSql.') then 1 else 0 end) as attention, '.
                'sum(case when ('.$latestJobStatusSql.") in ('pending', 'processing', 'queued', 'running') then 1 else 0 end) as pending",
                ['expired', 'reset', 'invalid_account', 'failed'],
            )
            ->first();

        return $this->formatSummaryRow($summary);
    }

    /**
     * @return array<string, int>
     */
    private function formatSummaryRow(object|null $summary): array
    {
        $total = $this->summaryValue($summary, 'total');
        $failed = $this->summaryValue($summary, 'failed');
        $attention = $this->summaryValue($summary, 'attention');
        $pending = $this->summaryValue($summary, 'pending');

        return [
            'total' => $total,
            'healthy' => max(0, $total - $attention),
            'attention' => $attention,
            'failed' => $failed,
            'pending' => $pending,
            'reprocessable' => $failed,
        ];
    }

    private function summaryValue(object|null $summary, string $key): int
    {
        if ($summary === null) {
            return 0;
        }

        if (property_exists($summary, $key)) {
            return (int) $summary->{$key};
        }

        if (method_exists($summary, 'getAttribute')) {
            return (int) ($summary->getAttribute($key) ?? 0);
        }

        return 0;
    }

    public function currentFailedSyncAccountsQuery(): Builder
    {
        return $this->applyCurrentSyncFailureCondition(
            $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query())->where('sync_enabled', true),
        );
    }

    public function applyCurrentSyncFailureCondition(Builder $query): Builder
    {
        return $query->where('sync_enabled', true)
            ->whereRaw($this->currentSyncFailureSql());
    }

    public function applyCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $query->where('sync_enabled', true)
            ->where(function (Builder $query): void {
                $query->whereRaw($this->currentSyncFailureSql())
                    ->orWhere('requires_resync', true)
                    ->orWhereIn('checkpoint_status', ['expired', 'reset', 'invalid_account', 'failed']);
            });
    }

    public function applyNoCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('sync_enabled', false)
                ->orWhere(function (Builder $query): void {
                    $query->where('sync_enabled', true)
                        ->where('requires_resync', false)
                        ->whereNotIn('checkpoint_status', ['expired', 'reset', 'invalid_account', 'failed'])
                        ->whereRaw('not ('.$this->currentSyncFailureSql().')');
                });
        });
    }

    /**
     * @param  array<int, string>  $statuses
     */
    public function applyLatestJobStatusCondition(Builder $query, array $statuses): Builder
    {
        $quotedStatuses = implode(', ', array_map(static fn (string $status): string => DB::getPdo()->quote($status), $statuses));

        return $query->whereRaw('('.$this->latestJobStatusSql().') in ('.$quotedStatuses.')');
    }

    public function latestJobStatusSql(): string
    {
        return <<<'SQL'
select status
from sync_jobs
where sync_jobs.calendar_account_id = calendar_accounts.id
  and sync_jobs.status <> 'superseded'
order by updated_at desc, created_at desc
limit 1
SQL;
    }

    public function currentSyncFailureSql(): string
    {
        return '((('.$this->latestJobStatusSql().") in ('failed', 'permanent_error'))"
            .' or ((('.$this->latestJobStatusSql().') is null) and (last_sync_error_code is not null or last_sync_error_message is not null)))';
    }
}
