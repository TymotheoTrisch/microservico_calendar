<?php

namespace App\Application\Services;

use App\Domain\CalendarEvent\Policies\ReconciliationRepairPolicy;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Support\Exceptions\CalendarEventNotFoundException;
use Illuminate\Database\Eloquent\Builder;

final class ReconciliationFindingPersistence
{
    public function __construct(
        private readonly ReconciliationRepairPolicy $repairPolicy,
        private readonly AuditTrailService $auditTrailService,
    ) {
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array{models: array<int, CalendarEventReconciliationFindingModel>, created: int, updated: int, resolved: int, reopened: int, ignored_skipped: int}
     */
    public function persist(string $eventId, array $findings): array
    {
        $event = CalendarEventModel::withTrashed()->find($eventId);

        if (! $event instanceof CalendarEventModel) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $codes = array_values(array_unique(array_map(static fn (array $finding): string => (string) $finding['code'], $findings)));
        $resolvedModels = CalendarEventReconciliationFindingModel::query()
            ->where('calendar_event_id', $eventId)
            ->whereIn('status', ['open', 'reopened', 'failed_repair'])
            ->when($codes !== [], fn (Builder $query) => $query->whereNotIn('finding_code', $codes))
            ->get();

        foreach ($resolvedModels as $resolvedFinding) {
            $resolvedFinding->forceFill([
                'status' => 'resolved',
                'resolved_at' => now(),
            ])->save();
            $this->audit('finding_resolved', $resolvedFinding, 'resolved');
        }

        $persisted = [];
        $created = 0;
        $updated = 0;
        $reopened = 0;
        $ignoredSkipped = 0;

        foreach ($findings as $finding) {
            $code = (string) $finding['code'];
            $policy = $this->repairPolicy->evaluateArray($finding);
            $attributes = [
                'calendar_account_id' => $event->getAttribute('calendar_account_id'),
                'owner_email' => $event->getAttribute('owner_email'),
                'severity' => (string) $finding['severity'],
                'recommended_action' => $policy['allowed_action'] ?? ($finding['recommended_action'] ?? null),
                'auto_repairable' => $policy['auto_repairable'],
                'safe_to_run' => $policy['safe_to_run'],
                'evidence' => array_merge($finding['evidence'] ?? [], [
                    'repair_policy' => [
                        'manual_review' => $policy['manual_review'],
                        'reason' => $policy['reason'],
                    ],
                ]),
                'detected_at' => now(),
                'last_seen_at' => now(),
                'resolved_at' => null,
                'repair_error' => null,
            ];

            $model = CalendarEventReconciliationFindingModel::query()
                ->where('calendar_event_id', $eventId)
                ->where('finding_code', $code)
                ->orderByRaw("case status when 'open' then 1 when 'reopened' then 2 when 'running_action' then 3 when 'failed_repair' then 4 when 'ignored' then 5 when 'resolved' then 6 else 7 end")
                ->orderByDesc('updated_at')
                ->first();

            if ($model instanceof CalendarEventReconciliationFindingModel && (string) $model->getAttribute('status') === 'ignored') {
                $model->forceFill([
                    'evidence' => $attributes['evidence'],
                    'last_seen_at' => now(),
                ])->save();
                $ignoredSkipped++;
                $this->audit('finding_ignored', $model, 'ignored', 'Finding ignored still persists.');
                continue;
            }

            if ($model instanceof CalendarEventReconciliationFindingModel) {
                $wasResolved = (string) $model->getAttribute('status') === 'resolved';
                $model->forceFill(array_merge($attributes, [
                    'status' => $wasResolved ? 'reopened' : $model->getAttribute('status'),
                ]))->save();
                $wasResolved ? $reopened++ : $updated++;
                $this->audit($wasResolved ? 'finding_reopened' : 'finding_updated', $model, (string) $model->getAttribute('status'));
            } else {
                $model = CalendarEventReconciliationFindingModel::query()->create(array_merge($attributes, [
                    'calendar_event_id' => $eventId,
                    'finding_code' => $code,
                    'status' => 'open',
                ]));
                $created++;
                $this->audit('finding_created', $model, 'open');
            }

            $persisted[] = $model;
        }

        return [
            'models' => $persisted,
            'created' => $created,
            'updated' => $updated,
            'resolved' => $resolvedModels->count(),
            'reopened' => $reopened,
            'ignored_skipped' => $ignoredSkipped,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(string $operation, CalendarEventReconciliationFindingModel $finding, string $status, ?string $reason = null, array $metadata = []): void
    {
        $this->auditTrailService->record(
            sourceSystem: 'admin_panel',
            operationType: $operation,
            entityType: 'calendar_event_reconciliation_finding',
            entityId: (string) $finding->getAttribute('id'),
            status: $status,
            provider: 'microsoft_graph',
            errorMessage: $status === 'failed' || $status === 'blocked' ? $reason : null,
            metadata: array_merge([
                'event_id' => $finding->getAttribute('calendar_event_id'),
                'finding_code' => $finding->getAttribute('finding_code'),
                'recommended_action' => $finding->getAttribute('recommended_action'),
                'reason' => $reason,
            ], $metadata),
        );
    }
}
