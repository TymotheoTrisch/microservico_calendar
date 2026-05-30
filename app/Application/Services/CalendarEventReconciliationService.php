<?php

namespace App\Application\Services;

use App\Application\Admin\Actions\AdminOperationalActionService;
use App\Domain\CalendarEvent\Policies\ReconciliationRepairPolicy;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

final class CalendarEventReconciliationService
{
    /**
     * @var array<int, string>
     */
    private array $calendarGlobalGraphJobTypes = [
        'graph_calendar_global_create',
        'graph_calendar_global_update',
        'graph_calendar_global_delete',
        'graph_calendar_global_respond',
        'graph_calendar_global_cancel',
        'graph_calendar_global_forward',
        'admin_event_rehydrate',
    ];

    public function __construct(
        private readonly EventPublicationDiagnosticsResolver $diagnosticsResolver,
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

        $findings = $this->detectFindings($event);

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
     * @return array<int, array<string, mixed>>
     */
    private function detectFindings(CalendarEventModel $event): array
    {
        $eventId = (string) $event->getAttribute('id');
        $diagnostics = $this->diagnosticsResolver->resolveForEventIds([$eventId])[$eventId] ?? [];
        $eventLink = $this->eventLink($eventId);
        $jobs = $this->syncJobs($eventId);
        $latestJob = $jobs->first();
        $failedJob = $jobs->first(fn (SyncJobModel $job): bool => (string) $job->getAttribute('status') === 'failed');
        $findings = [];
        $activeLink = $eventLink instanceof EventLinkModel && in_array((string) $eventLink->getAttribute('link_status'), ['linked', 'updated'], true);
        $linkDeleted = $eventLink instanceof EventLinkModel && (string) $eventLink->getAttribute('link_status') === 'deleted';
        $isCalendarGlobal = (string) $event->getAttribute('source_system') === 'calendar_global';

        if ($isCalendarGlobal && ! $activeLink && empty($event->getAttribute('deleted_at')) && (($diagnostics['graph_link_status'] ?? null) === 'missing')) {
            $findings[] = $this->finding('missing_graph_link', 'error', 'Evento Calendar Global sem link ativo com Microsoft Graph.', 'mark_requires_manual_review', false, false, [
                'diagnostics' => $this->compactDiagnostics($diagnostics),
                'event_status' => $event->getAttribute('status'),
            ]);
        }

        if ($linkDeleted && empty($event->getAttribute('deleted_at')) && (string) $event->getAttribute('status') !== 'deleted') {
            $findings[] = $this->finding('link_deleted_with_active_event', 'error', 'Link Graph marcado como deleted enquanto o evento local segue ativo.', 'mark_requires_manual_review', false, false, [
                'event_link_id' => $eventLink?->getAttribute('id'),
                'link_status' => $eventLink?->getAttribute('link_status'),
                'event_status' => $event->getAttribute('status'),
            ]);
        }

        if ($jobs->contains(fn (SyncJobModel $job): bool => (string) $job->getAttribute('status') === 'completed') && ! $activeLink && empty($event->getAttribute('deleted_at'))) {
            $findings[] = $this->finding('completed_job_without_graph_link', 'error', 'Existe job Graph completo, mas nenhum link Graph ativo foi encontrado.', 'mark_requires_manual_review', false, false, [
                'completed_job_ids' => $jobs->filter(fn (SyncJobModel $job): bool => (string) $job->getAttribute('status') === 'completed')->pluck('id')->values()->all(),
            ]);
        }

        if ($failedJob instanceof SyncJobModel || in_array((string) ($diagnostics['operation_state'] ?? ''), ['failed', 'retrying'], true)) {
            $findings[] = $this->finding('failed_operation', 'error', 'Ha operacao Graph falha ou em retry associada ao evento.', 'reprocess_failed_job', $failedJob instanceof SyncJobModel, $failedJob instanceof SyncJobModel, [
                'failed_sync_job_id' => $failedJob?->getAttribute('id'),
                'error_code' => $failedJob?->getAttribute('error_code') ?? ($diagnostics['error_code'] ?? null),
                'operation_state' => $diagnostics['operation_state'] ?? null,
            ]);
        }

        $this->appendStaleJobFindings($findings, $jobs);

        if ($this->graphPayloadIsLimited($event)) {
            $findings[] = $this->finding('graph_payload_limited', 'warning', 'Evento possui payload Graph limitado/incompleto e pode precisar de reidratacao.', 'rehydrate_event', true, true, [
                'metadata' => $this->metadataEvidence($event),
            ]);
        }

        if ((string) $event->getAttribute('source_system') === 'microsoft_graph' && $this->externalEventIsIncomplete($event)) {
            $findings[] = $this->finding('external_event_incomplete', 'warning', 'Evento importado do Graph parece incompleto para uso operacional.', 'rehydrate_event', true, true, [
                'title' => $event->getAttribute('title'),
                'metadata' => $this->metadataEvidence($event),
            ]);
        }

        if ($isCalendarGlobal && $jobs->isEmpty() && ! $activeLink && empty($event->getAttribute('deleted_at'))) {
            $findings[] = $this->finding('calendar_global_without_publication_job', 'warning', 'Evento Calendar Global sem job de publicacao e sem link Graph.', 'run_range_sync', $this->eventHasRangeSyncContext($event), $this->eventHasRangeSyncContext($event), [
                'calendar_account_id' => $event->getAttribute('calendar_account_id'),
                'starts_at' => $this->formatDate($event->getAttribute('starts_at')),
                'ends_at' => $this->formatDate($event->getAttribute('ends_at')),
            ]);
        }

        if (! empty($event->getAttribute('deleted_at')) && $activeLink) {
            $findings[] = $this->finding('event_soft_deleted_but_link_active', 'critical', 'Evento local soft-deletado ainda possui link Graph ativo.', 'mark_requires_manual_review', false, false, [
                'event_link_id' => $eventLink?->getAttribute('id'),
                'link_status' => $eventLink?->getAttribute('link_status'),
                'deleted_at' => $this->formatDate($event->getAttribute('deleted_at')),
            ]);
        }

        if ($latestJob instanceof SyncJobModel && (string) $latestJob->getAttribute('job_type') === 'graph_calendar_global_delete' && in_array((string) $latestJob->getAttribute('status'), ['pending', 'processing'], true) && $this->isStale($latestJob)) {
            $findings[] = $this->finding('delete_pending_too_long', 'error', 'Delete Graph do Calendar Global esta pendente por tempo excessivo.', 'mark_requires_manual_review', false, false, [
                'sync_job_id' => $latestJob->getAttribute('id'),
                'status' => $latestJob->getAttribute('status'),
            ]);
        }

        if (in_array((string) $event->getAttribute('organization_resolution_status'), ['pending', 'conflict', 'unresolved'], true)) {
            $findings[] = $this->finding('organization_unresolved', 'warning', 'Snapshot de equipe/setor do evento nao esta resolvido.', 'mark_requires_manual_review', false, false, [
                'organization_resolution_status' => $event->getAttribute('organization_resolution_status'),
                'organization_resolution_source' => $event->getAttribute('organization_resolution_source'),
            ]);
        }

        if ($this->timezoneIsUnmapped($event)) {
            $findings[] = $this->finding('timezone_unmapped', 'warning', 'Timezone original do Graph nao foi mapeado e pode ter caido em fallback UTC.', 'mark_requires_manual_review', false, false, [
                'timezone' => $event->getAttribute('timezone'),
                'metadata' => $this->metadataEvidence($event),
            ]);
        }

        if ($this->syncCheckpointMissing($event)) {
            $findings[] = $this->finding('sync_checkpoint_missing', 'warning', 'Conta do evento ainda nao possui checkpoint de sincronizacao local.', 'run_range_sync', $this->eventHasRangeSyncContext($event), $this->eventHasRangeSyncContext($event), [
                'calendar_account_id' => $event->getAttribute('calendar_account_id'),
            ]);
        }

        $lastAccountJob = $this->lastAccountSyncJob($event);
        if ($lastAccountJob instanceof SyncJobModel && (string) $lastAccountJob->getAttribute('status') === 'failed') {
            $errorCode = (string) $lastAccountJob->getAttribute('error_code');
            $errorMessage = (string) $lastAccountJob->getAttribute('error_message');
            $findingCode = $this->isExpiredDeltaTokenFailure($errorCode, $errorMessage)
                ? 'sync_checkpoint_expired'
                : match ($errorCode) {
                    'GRAPH_AUTHENTICATION_FAILED' => 'graph_auth_failed',
                    'GRAPH_RATE_LIMITED' => 'graph_throttled',
                    default => 'incremental_sync_failed',
                };
            $recommendedAction = $findingCode === 'sync_checkpoint_expired' ? 'run_full_sync' : 'manual_review';
            $autoRepairable = $findingCode === 'sync_checkpoint_expired' && $this->hasNoActiveAccountSyncJob((string) $event->getAttribute('calendar_account_id'));

            $findings[] = $this->finding($findingCode, 'error', 'Ultimo sync da conta do evento falhou; o vinculo do evento pode continuar valido.', $recommendedAction, $autoRepairable, $autoRepairable, [
                'failed_sync_job_id' => $lastAccountJob->getAttribute('id'),
                'job_type' => $lastAccountJob->getAttribute('job_type'),
                'error_code' => $errorCode,
                'account_sync_failure' => true,
                'event_link_semantics' => 'event_link_state_is_separate_from_account_sync_state',
            ]);
        }

        return $this->uniqueFindings($findings);
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     */
    private function appendStaleJobFindings(array &$findings, Collection $jobs): void
    {
        foreach ($jobs as $job) {
            $status = (string) $job->getAttribute('status');

            if (! in_array($status, ['pending', 'processing', 'retrying'], true) || ! $this->isStale($job)) {
                continue;
            }

            $code = match ($status) {
                'pending' => 'pending_too_long',
                'processing' => 'processing_stale',
                default => 'retrying_too_long',
            };
            $findings[] = $this->finding($code, $status === 'processing' ? 'error' : 'warning', "Job Graph {$status} por tempo excessivo.", 'mark_requires_manual_review', false, false, [
                'sync_job_id' => $job->getAttribute('id'),
                'job_type' => $job->getAttribute('job_type'),
                'status' => $status,
                'created_at' => $this->formatDate($job->getAttribute('created_at')),
                'started_at' => $this->formatDate($job->getAttribute('started_at')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function finding(string $code, string $severity, string $message, string $recommendedAction, bool $autoRepairable, bool $safeToRun, array $evidence): array
    {
        return [
            'code' => $code,
            'severity' => $severity,
            'message' => $message,
            'recommended_action' => $recommendedAction,
            'auto_repairable' => $autoRepairable,
            'safe_to_run' => $safeToRun,
            'evidence' => array_merge(['message' => $message], $evidence),
            'created_at' => $this->formatDate(now()),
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

        $accepted = $this->syncAdministrationService->requestReprocess($syncJobId, (string) ($event->getAttribute('source_system') ?: 'calendar_global'));

        return [
            'operation' => 'reprocess_failed_job',
            'sync_job_id' => $accepted->syncJobId,
            'status' => $accepted->status,
            'next_step' => 'Acompanhe o novo job em Jobs e atualize a telemetry do evento.',
        ];
    }

    private function runRangeSync(CalendarEventModel $event): array
    {
        if (! $this->eventHasRangeSyncContext($event)) {
            return [
                'operation' => 'run_range_sync',
                'status' => 'blocked',
                'error_code' => 'RECONCILIATION_RANGE_CONTEXT_MISSING',
                'next_step' => 'Conta ou periodo do evento insuficiente para agendar sync range.',
            ];
        }

        $accepted = $this->syncAdministrationService->requestRangeSync(
            (string) $event->getAttribute('calendar_account_id'),
            (string) ($event->getAttribute('source_system') ?: 'calendar_global'),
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
            (string) ($event->getAttribute('source_system') ?: 'calendar_global'),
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

    private function eventLink(string $eventId): ?EventLinkModel
    {
        return EventLinkModel::query()
            ->where('calendar_event_id', $eventId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();
    }

    /**
     * @return Collection<int, SyncJobModel>
     */
    private function syncJobs(string $eventId): Collection
    {
        return SyncJobModel::query()
            ->where('provider', 'microsoft_graph')
            ->whereIn('job_type', $this->calendarGlobalGraphJobTypes)
            ->where(function (Builder $query) use ($eventId): void {
                $query->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->get();
    }

    private function lastAccountSyncJob(CalendarEventModel $event): ?SyncJobModel
    {
        $accountId = $event->getAttribute('calendar_account_id');

        if (! is_string($accountId) || $accountId === '') {
            return null;
        }

        return SyncJobModel::query()
            ->where('calendar_account_id', $accountId)
            ->whereIn('job_type', ['sync_full_account', 'sync_incremental_account', 'sync_range_account'])
            ->where('status', '!=', 'superseded')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    private function isStale(SyncJobModel $job): bool
    {
        $threshold = max(60, (int) config('services.sync.stale_job_seconds', 300));
        $reference = $job->getAttribute('started_at') ?? $job->getAttribute('updated_at') ?? $job->getAttribute('created_at');

        return $reference instanceof DateTimeInterface && $reference->getTimestamp() <= now()->subSeconds($threshold)->getTimestamp();
    }

    private function graphPayloadIsLimited(CalendarEventModel $event): bool
    {
        $metadata = $event->getAttribute('metadata') ?? [];

        return (bool) ($metadata['graph_payload_limited'] ?? false)
            || (bool) ($metadata['graph']['payload_limited'] ?? false)
            || (bool) ($metadata['microsoft_graph']['payload_limited'] ?? false);
    }

    private function externalEventIsIncomplete(CalendarEventModel $event): bool
    {
        return $this->graphPayloadIsLimited($event)
            || str_contains(mb_strtolower((string) $event->getAttribute('title')), 'external event')
            || $event->getAttribute('organizer') === null;
    }

    private function timezoneIsUnmapped(CalendarEventModel $event): bool
    {
        $metadata = $event->getAttribute('metadata') ?? [];

        return (bool) ($metadata['graph_timezone_unmapped'] ?? false)
            || (string) ($metadata['graph_timezone_resolution'] ?? '') === 'fallback_unknown_timezone_utc'
            || (string) ($metadata['timezone_resolution'] ?? '') === 'fallback_unknown_timezone_utc';
    }

    private function syncCheckpointMissing(CalendarEventModel $event): bool
    {
        $accountId = $event->getAttribute('calendar_account_id');

        if (! is_string($accountId) || $accountId === '') {
            return false;
        }

        return ! SyncCheckpointModel::query()
            ->where('calendar_account_id', $accountId)
            ->where('provider', 'microsoft_graph')
            ->exists();
    }

    private function hasNoActiveAccountSyncJob(string $accountId): bool
    {
        if ($accountId === '') {
            return false;
        }

        return ! SyncJobModel::query()
            ->where('calendar_account_id', $accountId)
            ->whereIn('job_type', ['sync_full_account', 'sync_incremental_account', 'sync_range_account'])
            ->whereIn('status', ['pending', 'processing'])
            ->exists();
    }

    private function isExpiredDeltaTokenFailure(?string $errorCode, ?string $errorMessage): bool
    {
        if ($errorCode === 'GRAPH_DELTA_TOKEN_EXPIRED') {
            return true;
        }

        $message = mb_strtolower((string) $errorMessage);

        return $errorCode === 'GRAPH_PERMANENT_ERROR'
            && (str_contains($message, 'syncstatenotfound')
                || str_contains($message, 'sync state generation')
                || str_contains($message, 'deltatoken')
                || str_contains($message, 'delta token'));
    }

    private function eventHasRangeSyncContext(CalendarEventModel $event): bool
    {
        return is_string($event->getAttribute('calendar_account_id'))
            && $event->getAttribute('calendar_account_id') !== ''
            && $event->getAttribute('starts_at') instanceof DateTimeInterface
            && $event->getAttribute('ends_at') instanceof DateTimeInterface;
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

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array<int, array<string, mixed>>
     */
    private function uniqueFindings(array $findings): array
    {
        $byCode = [];

        foreach ($findings as $finding) {
            $byCode[(string) $finding['code']] = $finding;
        }

        return array_values($byCode);
    }

    /**
     * @param  array<string, mixed>  $diagnostics
     * @return array<string, mixed>
     */
    private function compactDiagnostics(array $diagnostics): array
    {
        return array_intersect_key($diagnostics, array_flip([
            'state',
            'operation_state',
            'operation_type',
            'graph_link_status',
            'error_code',
            'flags',
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function metadataEvidence(CalendarEventModel $event): array
    {
        $metadata = $event->getAttribute('metadata') ?? [];

        if (! is_array($metadata)) {
            return [];
        }

        return array_intersect_key($metadata, array_flip([
            'graph_payload_limited',
            'graph_timezone_unmapped',
            'graph_timezone_resolution',
            'timezone_resolution',
            'original_start_time_zone',
            'original_end_time_zone',
        ]));
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }
}
