<?php

namespace App\Application\Services;

use App\Application\Admin\Actions\AdminOperationalActionService;
use App\Domain\CalendarEvent\Policies\ReconciliationRepairPolicy;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

final class CalendarEventReconciliationService
{
    public function __construct(
        private readonly ReconciliationFindingDetector $findingDetector,
        private readonly ReconciliationFindingPersistence $findingPersistence,
        private readonly SyncAdministrationService $syncAdministrationService,
        private readonly AdminOperationalActionService $adminOperationalActionService,
        private readonly AuditTrailService $auditTrailService,
        private readonly ReconciliationRepairPolicy $repairPolicy,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function analyzeEvent(string $eventId): array
    {
        $event = CalendarEventModel::withTrashed()->with('account')->find($eventId);

        if (! $event instanceof CalendarEventModel) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $findings = $this->findingDetector->detect($event);

        return [
            'event_id' => $eventId,
            'findings' => $findings,
            'summary' => $this->summary($findings),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function summarizeEvent(string $eventId): array
    {
        $openPersisted = CalendarEventReconciliationFindingModel::query()
            ->where('calendar_event_id', $eventId)
            ->where('status', 'open')
            ->orderByDesc('detected_at')
            ->get()
            ->map(fn (CalendarEventReconciliationFindingModel $finding): array => $this->mapFinding($finding))
            ->values()
            ->all();

        $runtime = $this->analyzeEvent($eventId);
        $byCode = [];

        foreach (array_merge($openPersisted, $runtime['findings']) as $finding) {
            $byCode[(string) $finding['code']] = $finding;
        }

        $findings = array_values($byCode);

        return [
            'findings' => $findings,
            'summary' => $this->summary($findings),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function reconcile(array $filters, bool $apply = false, bool $autoRepair = false): array
    {
        $startedAt = microtime(true);
        $schedulerRun = (bool) ($filters['scheduler_run'] ?? false);
        $this->auditScheduler($schedulerRun ? 'scheduler_started' : 'reconciliation_started', 'running', null, ['filters' => $this->safeFilters($filters), 'apply' => $apply, 'auto_repair' => $autoRepair]);

        $events = $this->eventQuery($filters)
            ->limit(max(1, min(500, (int) ($filters['limit'] ?? config('services.reconciliation.batch_size', 100)))))
            ->get();

        $scanned = 0;
        $findingsCount = 0;
        $persistedCount = 0;
        $created = 0;
        $updated = 0;
        $resolved = 0;
        $reopened = 0;
        $ignoredSkipped = 0;
        $autoRepairAttempted = 0;
        $autoRepairSucceeded = 0;
        $autoRepairFailed = 0;
        $actions = [];
        $eventResults = [];

        try {
            foreach ($events as $event) {
                $scanned++;
                $analysis = $this->analyzeEvent((string) $event->getAttribute('id'));
                $filteredFindings = $this->filterFindings($analysis['findings'], $filters);
                $findingsCount += count($filteredFindings);

                if ($apply) {
                    $persisted = $this->persistFindings((string) $event->getAttribute('id'), $filteredFindings);
                    $persistedModels = $persisted['models'];
                    $persistedCount += count($persistedModels);
                    $created += $persisted['created'];
                    $updated += $persisted['updated'];
                    $resolved += $persisted['resolved'];
                    $reopened += $persisted['reopened'];
                    $ignoredSkipped += $persisted['ignored_skipped'];

                    if ($autoRepair && (bool) config('services.reconciliation.auto_repair_enabled', false)) {
                        foreach ($persistedModels as $finding) {
                            if (! (bool) $finding->getAttribute('auto_repairable') || ! (bool) $finding->getAttribute('safe_to_run')) {
                                $this->audit('auto_repair_skipped', $finding, 'skipped', 'Finding is not safe for automatic repair.');
                                continue;
                            }

                            $autoRepairAttempted++;

                            try {
                                $actions[] = $this->runFindingAction($finding, automatic: true);
                                $autoRepairSucceeded++;
                            } catch (Throwable $exception) {
                                $autoRepairFailed++;
                                $this->markFailedRepair($finding, $exception->getMessage());
                            }
                        }
                    }
                }

                $eventResults[] = [
                    'event_id' => $event->getAttribute('id'),
                    'findings' => $filteredFindings,
                    'summary' => $this->summary($filteredFindings),
                ];
            }

            $result = [
                'dry_run' => ! $apply,
                'apply' => $apply,
                'auto_repair' => $autoRepair && (bool) config('services.reconciliation.auto_repair_enabled', false),
                'scanned' => $scanned,
                'events_scanned' => $scanned,
                'findings' => $findingsCount,
                'persisted_findings' => $persistedCount,
                'created' => $created,
                'updated' => $updated,
                'resolved' => $resolved,
                'reopened' => $reopened,
                'ignored_skipped' => $ignoredSkipped,
                'findings_created' => $created,
                'findings_updated' => $updated,
                'findings_resolved' => $resolved,
                'auto_repairs_attempted' => $autoRepairAttempted,
                'auto_repairs_succeeded' => $autoRepairSucceeded,
                'auto_repairs_failed' => $autoRepairFailed,
                'auto_repair_attempted' => $autoRepairAttempted,
                'auto_repair_succeeded' => $autoRepairSucceeded,
                'auto_repair_failed' => $autoRepairFailed,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'actions' => $actions,
                'events' => $eventResults,
            ];

            if ($apply) {
                $this->createOperationalAlerts();
            }

            $this->auditScheduler($schedulerRun ? 'scheduler_finished' : 'reconciliation_finished', 'completed', null, $result, $result['duration_ms']);

            return $result;
        } catch (Throwable $exception) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->auditScheduler($schedulerRun ? 'scheduler_failed' : 'reconciliation_failed', 'failed', $exception->getMessage(), ['filters' => $this->safeFilters($filters)], $durationMs);
            $this->createAlert($schedulerRun ? 'scheduler_failed' : 'reconciliation_failed', 'critical', 'A execucao da reconciliacao falhou.', [
                'error' => $exception->getMessage(),
                'scheduler_run' => $schedulerRun,
            ]);

            throw $exception;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array{models: array<int, CalendarEventReconciliationFindingModel>, created: int, updated: int, resolved: int, reopened: int, ignored_skipped: int}
     */
    public function persistFindings(string $eventId, array $findings): array
    {
        return $this->findingPersistence->persist($eventId, $findings);
    }

    /**
     * @return array<string, mixed>
     */
    public function runFindingAction(CalendarEventReconciliationFindingModel $finding, bool $automatic = false): array
    {
        if (! in_array((string) $finding->getAttribute('status'), ['open', 'reopened', 'failed_repair'], true)) {
            return $this->blockedAction($finding, 'Finding is not open.');
        }

        if (! (bool) $finding->getAttribute('safe_to_run')) {
            return $this->blockedAction($finding, 'Finding action is not safe to run automatically.');
        }

        $action = (string) $finding->getAttribute('recommended_action');
        $eventId = (string) $finding->getAttribute('calendar_event_id');
        $event = CalendarEventModel::withTrashed()->find($eventId);

        if (! $event instanceof CalendarEventModel) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $finding->forceFill([
            'status' => 'running_action',
            'action_started_at' => now(),
            'repair_attempted_at' => now(),
        ])->save();
        $this->audit('auto_repair_started', $finding, 'running', null, ['automatic' => $automatic]);

        try {
            $result = match ($action) {
                'reprocess_failed_job' => $this->reprocessFailedJob($finding, $event),
                'rehydrate_event' => $this->adminOperationalActionService->rehydrateEvent($eventId),
                'run_range_sync' => $this->runRangeSync($event),
                'run_full_sync' => $this->runFullSync($event),
                'refresh_publication_diagnostics' => $this->analyzeEvent($eventId),
                default => $this->blockedAction($finding, "Action {$action} is not supported by reconciliation."),
            };

            if (($result['status'] ?? null) === 'blocked') {
                $finding->forceFill(['status' => 'open'])->save();

                return [
                    'finding_id' => $finding->getAttribute('id'),
                    'action' => $action,
                    'result' => $result,
                ];
            }

            $finding->forceFill([
                'status' => 'open',
                'repair_finished_at' => now(),
                'repair_error' => null,
            ])->save();
            $this->audit('auto_repair_succeeded', $finding, (string) ($result['status'] ?? 'completed'), null, [
                'action_result' => $result,
                'automatic' => $automatic,
            ]);

            return [
                'finding_id' => $finding->getAttribute('id'),
                'action' => $action,
                'result' => $result,
            ];
        } catch (Throwable $exception) {
            $this->markFailedRepair($finding, $exception->getMessage());

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function ignoreFinding(CalendarEventReconciliationFindingModel $finding, ?string $reason = null): array
    {
        $finding->forceFill([
            'status' => 'ignored',
            'resolved_at' => now(),
            'ignored_at' => now(),
        ])->save();

        $this->audit('finding_ignored', $finding, 'ignored', $reason);

        return $this->mapFinding($finding->refresh());
    }

    /**
     * @return array<string, mixed>
     */
    public function mapFinding(CalendarEventReconciliationFindingModel $finding): array
    {
        return [
            'id' => $finding->getAttribute('id'),
            'calendar_event_id' => $finding->getAttribute('calendar_event_id'),
            'calendar_account_id' => $finding->getAttribute('calendar_account_id'),
            'owner_email' => $finding->getAttribute('owner_email'),
            'code' => $finding->getAttribute('finding_code'),
            'finding_code' => $finding->getAttribute('finding_code'),
            'severity' => $finding->getAttribute('severity'),
            'message' => $finding->getAttribute('evidence')['message'] ?? null,
            'recommended_action' => $finding->getAttribute('recommended_action'),
            'auto_repairable' => (bool) $finding->getAttribute('auto_repairable'),
            'safe_to_run' => (bool) $finding->getAttribute('safe_to_run'),
            'status' => $finding->getAttribute('status'),
            'evidence' => $finding->getAttribute('evidence') ?? [],
            'detected_at' => $this->formatDate($finding->getAttribute('detected_at')),
            'resolved_at' => $this->formatDate($finding->getAttribute('resolved_at')),
            'ignored_at' => $this->formatDate($finding->getAttribute('ignored_at')),
            'last_seen_at' => $this->formatDate($finding->getAttribute('last_seen_at')),
            'action_started_at' => $this->formatDate($finding->getAttribute('action_started_at')),
            'repair_attempted_at' => $this->formatDate($finding->getAttribute('repair_attempted_at')),
            'repair_finished_at' => $this->formatDate($finding->getAttribute('repair_finished_at')),
            'repair_error' => $finding->getAttribute('repair_error'),
            'created_at' => $this->formatDate($finding->getAttribute('created_at')),
            'updated_at' => $this->formatDate($finding->getAttribute('updated_at')),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array<string, mixed>
     */
    private function summary(array $findings): array
    {
        $severity = $this->highestSeverity($findings);
        $safeFinding = collect($findings)->first(fn (array $finding): bool => (bool) ($finding['safe_to_run'] ?? false));

        return [
            'severity' => $severity,
            'open_count' => count($findings),
            'has_findings' => $findings !== [],
            'has_safe_action' => $safeFinding !== null,
            'recommended_action' => $safeFinding['recommended_action'] ?? ($findings[0]['recommended_action'] ?? 'none'),
        ];
    }

    private function highestSeverity(array $findings): string
    {
        $rank = ['info' => 0, 'warning' => 1, 'error' => 2, 'critical' => 3];
        $highest = 'info';

        foreach ($findings as $finding) {
            if (($rank[(string) $finding['severity']] ?? 0) > ($rank[$highest] ?? 0)) {
                $highest = (string) $finding['severity'];
            }
        }

        return $findings === [] ? 'info' : $highest;
    }

    private function reprocessFailedJob(CalendarEventReconciliationFindingModel $finding, CalendarEventModel $event): array
    {
        $evidence = $finding->getAttribute('evidence') ?? [];
        $syncJobId = $evidence['failed_sync_job_id'] ?? null;

        if (! is_string($syncJobId) || $syncJobId === '') {
            return $this->blockedAction($finding, 'No failed sync job id was available in evidence.');
        }

        $accepted = $this->syncAdministrationService->requestReprocess($syncJobId, (string) ($event->getAttribute('source_system') ?: 'admin_panel'));

        return [
            'operation' => 'reprocess_failed_job',
            'sync_job_id' => $accepted->syncJobId,
            'status' => $accepted->status,
            'next_step' => 'Acompanhe o novo job em Jobs e atualize a telemetry do evento.',
        ];
    }

    private function runRangeSync(CalendarEventModel $event): array
    {
        if (! $this->findingDetector->eventHasRangeSyncContext($event)) {
            return [
                'operation' => 'run_range_sync',
                'status' => 'blocked',
                'error_code' => 'RECONCILIATION_RANGE_CONTEXT_MISSING',
                'next_step' => 'Conta ou periodo do evento insuficiente para agendar sync range.',
            ];
        }

        $accepted = $this->syncAdministrationService->requestRangeSync(
            (string) $event->getAttribute('calendar_account_id'),
            (string) ($event->getAttribute('source_system') ?: 'admin_panel'),
            $this->formatDate($event->getAttribute('starts_at')) ?? '',
            $this->formatDate($event->getAttribute('ends_at')) ?? '',
        );

        return [
            'operation' => 'run_range_sync',
            'sync_job_id' => $accepted->syncJobId,
            'status' => $accepted->status,
            'next_step' => 'Acompanhe o sync range em Jobs e atualize a telemetry do evento.',
        ];
    }

    private function runFullSync(CalendarEventModel $event): array
    {
        $accountId = $event->getAttribute('calendar_account_id');

        if (! is_string($accountId) || $accountId === '') {
            return [
                'operation' => 'run_full_sync',
                'status' => 'blocked',
                'error_code' => 'RECONCILIATION_ACCOUNT_CONTEXT_MISSING',
                'next_step' => 'Conta insuficiente para agendar sync completo.',
            ];
        }

        $accepted = $this->syncAdministrationService->requestFullSync(
            $accountId,
            (string) ($event->getAttribute('source_system') ?: 'admin_panel'),
        );

        return [
            'operation' => 'run_full_sync',
            'sync_job_id' => $accepted->syncJobId,
            'status' => $accepted->status,
            'next_step' => 'Acompanhe o sync completo em Jobs; ele cria novo deltaLink seguro sem recriar publicacao.',
        ];
    }

    private function blockedAction(CalendarEventReconciliationFindingModel $finding, string $reason): array
    {
        $this->audit('reconciliation_action_blocked', $finding, 'blocked', $reason);

        return [
            'finding_id' => $finding->getAttribute('id'),
            'status' => 'blocked',
            'reason' => $reason,
            'next_step' => 'Revise a telemetry e execute reparo manual controlado.',
        ];
    }

    private function markFailedRepair(CalendarEventReconciliationFindingModel $finding, string $reason): void
    {
        $finding->forceFill([
            'status' => 'failed_repair',
            'repair_finished_at' => now(),
            'repair_error' => $reason,
        ])->save();

        $this->audit('auto_repair_failed', $finding, 'failed', $reason);
        $this->createAlert('auto_repair_failed', 'error', 'Auto-repair da reconciliacao falhou.', [
            'finding_id' => $finding->getAttribute('id'),
            'calendar_event_id' => $finding->getAttribute('calendar_event_id'),
            'finding_code' => $finding->getAttribute('finding_code'),
            'error' => $reason,
        ]);
    }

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

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function auditScheduler(string $operation, string $status, ?string $reason = null, array $metadata = [], ?int $durationMs = null): void
    {
        $this->auditTrailService->record(
            sourceSystem: 'admin_panel',
            operationType: $operation,
            entityType: 'calendar_event_reconciliation_scheduler',
            entityId: null,
            status: $status,
            provider: 'microsoft_graph',
            durationMs: $durationMs,
            errorMessage: $status === 'failed' ? $reason : null,
            metadata: $metadata,
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function createAlert(string $code, string $severity, string $message, array $context): void
    {
        $query = ReconciliationAlertModel::query()
            ->where('alert_code', $code)
            ->where('status', 'open');

        foreach (['finding_id', 'calendar_event_id'] as $key) {
            if (isset($context[$key]) && is_string($context[$key]) && $context[$key] !== '') {
                $query->where("context->{$key}", $context[$key]);
            }
        }

        $alert = $query->first();

        if ($alert instanceof ReconciliationAlertModel) {
            $alert->forceFill([
                'severity' => $severity,
                'message' => $message,
                'context' => array_merge($alert->getAttribute('context') ?? [], $context),
            ])->save();

            return;
        }

        $alert = ReconciliationAlertModel::query()->create([
            'alert_code' => $code,
            'severity' => $severity,
            'message' => $message,
            'status' => 'open',
            'context' => $context,
        ]);

        $this->auditTrailService->record(
            sourceSystem: 'admin_panel',
            operationType: 'alert_created',
            entityType: 'reconciliation_alert',
            entityId: (string) $alert->getAttribute('id'),
            status: 'open',
            provider: 'microsoft_graph',
            metadata: [
                'alert_code' => $code,
                'severity' => $severity,
            ],
        );
    }

    private function createOperationalAlerts(): void
    {
        $critical = CalendarEventReconciliationFindingModel::query()
            ->whereIn('status', ['open', 'reopened', 'failed_repair'])
            ->where('severity', 'critical')
            ->count();

        if ($critical > 0) {
            $this->createAlert('critical_findings_detected', 'critical', "{$critical} finding(s) critico(s) de reconciliacao estao abertos.", [
                'critical_count' => $critical,
            ]);
        }

        $stale = CalendarEventReconciliationFindingModel::query()
            ->where('status', 'running_action')
            ->where('action_started_at', '<=', now()->subMinutes((int) config('services.reconciliation.stale_processing_minutes', 30)))
            ->count();

        if ($stale > 0) {
            $this->createAlert('stale_processing_findings', 'error', "{$stale} finding(s) seguem em acao por tempo excessivo.", [
                'stale_count' => $stale,
            ]);
        }
    }

    /**
     * @return Builder<CalendarEventModel>
     */
    private function eventQuery(array $filters): Builder
    {
        $query = CalendarEventModel::withTrashed();

        foreach (['owner_email', 'calendar_account_id'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['event_id'] ?? null) !== null && $filters['event_id'] !== '') {
            $query->where('id', $filters['event_id']);
        }

        if (($filters['from'] ?? null) !== null && $filters['from'] !== '') {
            $query->where('starts_at', '>=', $filters['from']);
        }

        if (($filters['to'] ?? null) !== null && $filters['to'] !== '') {
            $query->where('starts_at', '<=', $filters['to']);
        }

        return $query->orderByDesc('updated_at')->orderByDesc('created_at');
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array<int, array<string, mixed>>
     */
    private function filterFindingsBySeverity(array $findings, mixed $severity): array
    {
        if (! is_string($severity) || $severity === '') {
            return $findings;
        }

        return array_values(array_filter($findings, static fn (array $finding): bool => (string) $finding['severity'] === $severity));
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function filterFindings(array $findings, array $filters): array
    {
        $filtered = $this->filterFindingsBySeverity($findings, $filters['severity'] ?? null);

        if (($filters['only_auto_repairable'] ?? false) === true) {
            $filtered = array_values(array_filter(
                $filtered,
                fn (array $finding): bool => $this->repairPolicy->evaluateArray($finding)['auto_repairable'],
            ));
        }

        if (($filters['manual_review_only'] ?? false) === true) {
            $filtered = array_values(array_filter(
                $filtered,
                fn (array $finding): bool => $this->repairPolicy->evaluateArray($finding)['manual_review'],
            ));
        }

        return $filtered;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function safeFilters(array $filters): array
    {
        return array_intersect_key($filters, array_flip([
            'owner_email',
            'calendar_account_id',
            'event_id',
            'from',
            'to',
            'severity',
            'status',
            'limit',
            'only_auto_repairable',
            'manual_review_only',
            'scheduler_run',
        ]));
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }
}
