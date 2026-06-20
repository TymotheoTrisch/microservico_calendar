<?php

namespace App\Application\Admin\Queries;

use App\Application\Services\AuditTrailService;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;

final readonly class AdminReconciliationAlertsQuery
{
    public function __construct(
        private AuditTrailService $auditTrailService,
        private AdminReconciliationReadModelMapper $mapper,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function alerts(array $filters): array
    {
        $query = ReconciliationAlertModel::query();

        foreach (['status', 'severity', 'alert_code'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        return [
            'items' => $query
                ->orderByRaw("case severity when 'critical' then 4 when 'error' then 3 when 'warning' then 2 else 1 end desc")
                ->orderByDesc('created_at')
                ->limit(max(1, min(100, (int) ($filters['per_page'] ?? 25))))
                ->get()
                ->map(fn (ReconciliationAlertModel $alert): array => $this->mapper->alert($alert))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function acknowledgeAlert(string $id): ?array
    {
        $alert = ReconciliationAlertModel::query()->find($id);

        if (! $alert instanceof ReconciliationAlertModel) {
            return null;
        }

        $alert->forceFill([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
        ])->save();

        $this->auditTrailService->record(
            sourceSystem: 'admin_panel',
            operationType: 'alert_acknowledged',
            entityType: 'reconciliation_alert',
            entityId: (string) $alert->getAttribute('id'),
            status: 'acknowledged',
            provider: 'microsoft_graph',
            metadata: [
                'alert_code' => $alert->getAttribute('alert_code'),
            ],
        );

        return $this->mapper->alert($alert->refresh());
    }
}
