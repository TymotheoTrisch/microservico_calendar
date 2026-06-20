<?php

namespace App\Application\Admin\Support;

use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final readonly class AdminSyncStatusSupport
{
    public function __construct(
        private AdminSyncStatusAccountQuery $accounts,
        private AdminSyncStatusStateQuery $state,
        private AdminSyncStatusFilterOptionsQuery $filterOptions,
        private AdminSyncStatusRelatedRecordsQuery $relatedRecords,
        private AdminSchemaInspector $schema,
        private AdminOperationsReadModelMapper $mapper,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function accountsBaseQuery(array $filters): Builder
    {
        return $this->accounts->accountsBaseQuery($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function syncStatusAccountsBaseQuery(array $filters): Builder
    {
        return $this->accounts->syncStatusAccountsBaseQuery($filters);
    }

    public function applySyncStateFilter(Builder $query, string $state): Builder
    {
        return $this->state->applySyncStateFilter($query, $state);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function syncStatusAccountsSummary(Builder $query, array $filters): array
    {
        return $this->state->summary($query, $filters);
    }

    public function currentFailedSyncAccountsQuery(): Builder
    {
        return $this->state->currentFailedSyncAccountsQuery();
    }

    public function applyCurrentSyncFailureCondition(Builder $query): Builder
    {
        return $this->state->applyCurrentSyncFailureCondition($query);
    }

    public function applyCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $this->state->applyCurrentSyncAttentionCondition($query);
    }

    public function applyNoCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $this->state->applyNoCurrentSyncAttentionCondition($query);
    }

    /**
     * @param  array<int, string>  $statuses
     */
    public function applyLatestJobStatusCondition(Builder $query, array $statuses): Builder
    {
        return $this->state->applyLatestJobStatusCondition($query, $statuses);
    }

    public function latestJobStatusSql(): string
    {
        return $this->state->latestJobStatusSql();
    }

    public function currentSyncFailureSql(): string
    {
        return $this->state->currentSyncFailureSql();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function currentFailedSyncJobs(array $filters, int $limit): array
    {
        if (! $this->hasTable('sync_jobs')) {
            return [];
        }

        $accountIds = $this->applyCurrentSyncFailureCondition($this->syncStatusAccountsBaseQuery($filters))
            ->limit(max(1, $limit))
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->values()
            ->all();

        return collect($this->latestJobsByAccount($accountIds))
            ->filter(static fn (SyncJobModel $job): bool => in_array((string) $job->getAttribute('status'), ['failed', 'permanent_error'], true))
            ->map(fn (SyncJobModel $job): array => $this->mapper->syncJob($job, false) ?? [])
            ->values()
            ->all();
    }

    /**
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public function syncStatusFilterOptions(): array
    {
        return $this->filterOptions->options();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function distinctValueOptions(Builder $query, string $column): array
    {
        return $this->filterOptions->distinctValueOptions($query, $column);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function organizationFilterOptions(Builder $query, string $codeColumn, string $nameColumn): array
    {
        return $this->filterOptions->organizationFilterOptions($query, $codeColumn, $nameColumn);
    }

    public function mapAccountCheckpoint(string $calendarAccountId): ?array
    {
        return $this->relatedRecords->mapAccountCheckpoint($calendarAccountId);
    }

    /**
     * @param  Collection<int, mixed>  $errors
     * @return array<string, mixed>
     */
    public function accountsForIntegrationErrors(Collection $errors): array
    {
        return $this->relatedRecords->accountsForIntegrationErrors($errors);
    }

    /**
     * @return array<int, string>
     */
    public function syncJobListColumns(): array
    {
        return $this->relatedRecords->syncJobListColumns();
    }

    /**
     * @param  array<int, string>  $accountIds
     * @return array<string, SyncJobModel>
     */
    public function latestJobsByAccount(array $accountIds): array
    {
        return $this->relatedRecords->latestJobsByAccount($accountIds);
    }

    /**
     * @param  array<int, string>  $accountIds
     * @return array<string, SyncCheckpointModel>
     */
    public function latestCheckpointsByAccount(array $accountIds): array
    {
        return $this->relatedRecords->latestCheckpointsByAccount($accountIds);
    }

    private function hasTable(string $table): bool
    {
        try {
            return $this->schema->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
