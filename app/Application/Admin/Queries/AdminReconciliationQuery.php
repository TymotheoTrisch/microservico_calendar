<?php

namespace App\Application\Admin\Queries;

final readonly class AdminReconciliationQuery
{
    public function __construct(
        private AdminReconciliationFindingsQuery $findings,
        private AdminReconciliationSummaryQuery $summary,
        private AdminReconciliationAlertsQuery $alerts,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function findings(array $filters): array
    {
        return $this->findings->findings($filters);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function finding(string $id): ?array
    {
        return $this->findings->finding($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return $this->summary->summary();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function alerts(array $filters): array
    {
        return $this->alerts->alerts($filters);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function acknowledgeAlert(string $id): ?array
    {
        return $this->alerts->acknowledgeAlert($id);
    }
}
