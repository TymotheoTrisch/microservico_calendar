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
        $total = (int) ($summary?->getAttribute('total') ?? 0);
        $failed = (int) ($summary?->getAttribute('failed') ?? 0);
        $attention = (int) ($summary?->getAttribute('attention') ?? 0);
        $pending = (int) ($summary?->getAttribute('pending') ?? 0);

        return [
            'total' => $total,
            'healthy' => max(0, $total - $attention),
            'attention' => $attention,
            'failed' => $failed,
            'pending' => $pending,
            'reprocessable' => $failed,
        ];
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
