<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Support\AdminOperationFormatters;
use App\Application\Admin\Support\AdminOperationalEntityScope;
use App\Application\Admin\Support\AdminOperationsJobSupport;
use App\Application\Admin\Support\AdminOperationsPaginator;
use App\Application\Admin\Support\AdminOperationsReadModelMapper;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Application\Admin\Support\AdminSyncStatusSupport;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

abstract class AdminOperationsQuerySupport
{
    public function __construct(
        protected readonly SensitiveDataSanitizer $sanitizer,
        protected readonly AdminCalendarAccessService $calendarAccess,
        protected readonly OperationalDateTimeFormatter $dateTimeFormatter,
        protected readonly AdminSchemaInspector $schema,
        protected readonly AdminOperationsPaginator $paginator,
        private readonly AdminOperationFormatters $formatters,
        private readonly AdminOperationsReadModelMapper $readModels,
        private readonly AdminOperationalEntityScope $entityScope,
        private readonly AdminOperationsJobSupport $jobsSupport,
        private readonly AdminSyncStatusSupport $syncStatusSupport,
    ) {
    }

    protected function mapAuditLog(AuditLogModel $log, bool $includeMetadata = false): array
    {
        return $this->readModels->auditLog($log, $includeMetadata);
    }

    protected function jobsBaseQuery(array $filters): Builder
    {
        return $this->entityScope->jobsBaseQuery($filters);
    }

    protected function applyOperationalEntityScope(Builder $query): void
    {
        $this->entityScope->applyOperationalEntityScope($query);
    }

    protected function canReadJob(SyncJobModel $job): bool
    {
        return $this->entityScope->canReadJob($job);
    }

    protected function accountsBaseQuery(array $filters): Builder
    {
        return $this->syncStatusSupport->accountsBaseQuery($filters);
    }

    protected function syncStatusAccountsBaseQuery(array $filters): Builder
    {
        return $this->syncStatusSupport->syncStatusAccountsBaseQuery($filters);
    }

    protected function applySyncStateFilter(Builder $query, string $state): Builder
    {
        return $this->syncStatusSupport->applySyncStateFilter($query, $state);
    }

    protected function syncStatusAccountsSummary(Builder $query, array $filters): array
    {
        return $this->syncStatusSupport->syncStatusAccountsSummary($query, $filters);
    }

    protected function mapSyncStatusAccount(
        CalendarAccountModel $account,
        ?SyncJobModel $latestJob,
        ?SyncCheckpointModel $checkpoint,
    ): array {
        return $this->readModels->syncStatusAccount($account, $latestJob, $checkpoint);
    }

    protected function currentFailedSyncAccountsQuery(): Builder
    {
        return $this->syncStatusSupport->currentFailedSyncAccountsQuery();
    }

    protected function applyCurrentSyncFailureCondition(Builder $query): Builder
    {
        return $this->syncStatusSupport->applyCurrentSyncFailureCondition($query);
    }

    protected function applyCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $this->syncStatusSupport->applyCurrentSyncAttentionCondition($query);
    }

    protected function applyNoCurrentSyncAttentionCondition(Builder $query): Builder
    {
        return $this->syncStatusSupport->applyNoCurrentSyncAttentionCondition($query);
    }

    protected function applyLatestJobStatusCondition(Builder $query, array $statuses): Builder
    {
        return $this->syncStatusSupport->applyLatestJobStatusCondition($query, $statuses);
    }

    protected function latestJobStatusSql(): string
    {
        return $this->syncStatusSupport->latestJobStatusSql();
    }

    protected function currentSyncFailureSql(): string
    {
        return $this->syncStatusSupport->currentSyncFailureSql();
    }

    protected function currentFailedSyncJobs(array $filters, int $limit): array
    {
        return $this->syncStatusSupport->currentFailedSyncJobs($filters, $limit);
    }

    protected function syncStatusFilterOptions(): array
    {
        return $this->syncStatusSupport->syncStatusFilterOptions();
    }

    protected function distinctValueOptions(Builder $query, string $column): array
    {
        return $this->syncStatusSupport->distinctValueOptions($query, $column);
    }

    protected function organizationFilterOptions(Builder $query, string $codeColumn, string $nameColumn): array
    {
        return $this->syncStatusSupport->organizationFilterOptions($query, $codeColumn, $nameColumn);
    }

    protected function jobsSummary(Builder $query): array
    {
        return $this->jobsSupport->jobsSummary($query);
    }

    protected function mapSyncJob(?SyncJobModel $job, bool $includePayload = true): ?array
    {
        return $this->readModels->syncJob($job, $includePayload);
    }

    protected function isJobAcknowledged(SyncJobModel $job): bool
    {
        return $this->readModels->isJobAcknowledged($job);
    }

    protected function jobAcknowledgedAt(SyncJobModel $job): ?string
    {
        return $this->readModels->jobAcknowledgedAt($job);
    }

    protected function eventIdFromPayload(mixed $payload): ?string
    {
        return AdminOperationsJobSupport::eventIdFromPayload($payload);
    }

    protected function integrationErrorsForJob(SyncJobModel $job, ?string $eventId, string $accountId): Collection
    {
        return $this->jobsSupport->integrationErrorsForJob($job, $eventId, $accountId);
    }

    protected function auditLogsForJob(SyncJobModel $job, ?string $eventId, string $accountId): Collection
    {
        return $this->jobsSupport->auditLogsForJob($job, $eventId, $accountId);
    }

    protected function jobTimeline(SyncJobModel $job, Collection $errors, Collection $auditLogs): array
    {
        return $this->readModels->jobTimeline($job, $errors, $auditLogs);
    }

    protected function mapAccountCheckpoint(string $calendarAccountId): ?array
    {
        return $this->syncStatusSupport->mapAccountCheckpoint($calendarAccountId);
    }

    protected function mapCheckpoint(?SyncCheckpointModel $checkpoint): ?array
    {
        return $this->readModels->checkpoint($checkpoint);
    }

    protected function accountsForIntegrationErrors(Collection $errors): array
    {
        return $this->syncStatusSupport->accountsForIntegrationErrors($errors);
    }

    protected function mapRelatedAccount(?CalendarAccountModel $account): ?array
    {
        return $this->readModels->relatedAccount($account);
    }

    protected function syncJobListColumns(): array
    {
        return $this->syncStatusSupport->syncJobListColumns();
    }

    protected function latestJobsByAccount(array $accountIds): array
    {
        return $this->syncStatusSupport->latestJobsByAccount($accountIds);
    }

    protected function latestCheckpointsByAccount(array $accountIds): array
    {
        return $this->syncStatusSupport->latestCheckpointsByAccount($accountIds);
    }

    protected function jobRecommendedAction(SyncJobModel $job): string
    {
        return $this->jobsSupport->jobRecommendedAction($job);
    }

    protected function isExpiredDeltaTokenFailure(?string $errorCode, ?string $errorMessage): bool
    {
        return $this->jobsSupport->isExpiredDeltaTokenFailure($errorCode, $errorMessage);
    }

    protected function hasTable(string $table): bool
    {
        try {
            return $this->schema->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    protected function formatDate(mixed $value): ?string
    {
        return $this->formatters->date($value);
    }

    protected function formatEventDate(mixed $value): ?string
    {
        return $this->formatters->eventDate($value);
    }
}
