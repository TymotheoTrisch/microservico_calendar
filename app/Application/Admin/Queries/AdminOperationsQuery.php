<?php

namespace App\Application\Admin\Queries;

final class AdminOperationsQuery
{
    public function __construct(
        private readonly AdminSyncStatusQuery $syncStatus,
        private readonly AdminAccountsQuery $accounts,
        private readonly AdminJobsQuery $jobs,
        private readonly AdminIntegrationErrorsQuery $integrationErrors,
        private readonly AdminAuditQuery $audit,
        private readonly AdminOrganizationQuery $organization,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function syncStatus(): array
    {
        return $this->syncStatus->summary();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function syncStatusAccounts(array $filters): array
    {
        return $this->syncStatus->accounts($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function accounts(array $filters): array
    {
        return $this->accounts->list($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function accountOptions(array $filters): array
    {
        return $this->accounts->options($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function jobs(array $filters): array
    {
        return $this->jobs->list($filters);
    }

    /**
     * @return array<string, mixed>
     */
    public function jobDetail(string $syncJobId): array
    {
        return $this->jobs->detail($syncJobId);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function integrationErrors(array $filters): array
    {
        return $this->integrationErrors->list($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function auditLogs(array $filters): array
    {
        return $this->audit->logs($filters);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function auditLog(string $auditLogId): ?array
    {
        return $this->audit->log($auditLogId);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function organization(array $filters = []): array
    {
        return $this->organization->get($filters);
    }
}