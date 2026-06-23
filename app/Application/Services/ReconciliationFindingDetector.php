<?php

namespace App\Application\Services;

use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Enums\SyncJobType;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;
use Illuminate\Support\Collection;

final class ReconciliationFindingDetector
{
    public function __construct(
        private readonly EventPublicationDiagnosticsResolver $diagnosticsResolver,
        private readonly ReconciliationFindingGraphState $graphState,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function detect(CalendarEventModel $event): array
    {
        $eventId = (string) $event->getAttribute('id');
        $diagnostics = $this->diagnosticsResolver->resolveForEventIds([$eventId])[$eventId] ?? [];
        $eventLink = $this->graphState->eventLink($eventId);
        $jobs = $this->graphState->syncJobs($eventId);
        $latestJob = $jobs->first();
        $findings = [];
        $activeLink = $eventLink instanceof EventLinkModel && in_array((string) $eventLink->getAttribute('link_status'), ['linked', 'updated'], true);
        $linkDeleted = $eventLink instanceof EventLinkModel && (string) $eventLink->getAttribute('link_status') === 'deleted';
        $deletionCompleted = $this->graphState->graphDeletionCompleted($event, $eventLink, $jobs);
        $failedJob = $this->graphState->currentFailedOperationJob($event, $eventLink, $jobs);
        $isGraphPublicationTarget = $activeLink || $jobs->isNotEmpty() || $this->eventHasRangeSyncContext($event);

        if ($isGraphPublicationTarget && ! $activeLink && empty($event->getAttribute('deleted_at')) && (($diagnostics['graph_link_status'] ?? null) === 'missing')) {
            $findings[] = $this->finding('missing_graph_link', 'error', 'Evento sem link ativo com Microsoft Graph.', 'mark_requires_manual_review', false, false, [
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

        if ($failedJob instanceof SyncJobModel || (! $deletionCompleted && in_array((string) ($diagnostics['operation_state'] ?? ''), ['failed', 'retrying'], true))) {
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

        if ($isGraphPublicationTarget && $jobs->isEmpty() && ! $activeLink && empty($event->getAttribute('deleted_at'))) {
            $findings[] = $this->finding('graph_event_without_publication_job', 'warning', 'Evento sem job de publicacao e sem link Graph.', 'run_range_sync', $this->eventHasRangeSyncContext($event), $this->eventHasRangeSyncContext($event), [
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

        if ($latestJob instanceof SyncJobModel && (string) $latestJob->getAttribute('job_type') === SyncJobType::GRAPH_EVENT_DELETE->value && in_array((string) $latestJob->getAttribute('status'), ['pending', 'processing'], true) && $this->isStale($latestJob)) {
            $findings[] = $this->finding('delete_pending_too_long', 'error', 'Delete Graph esta pendente por tempo excessivo.', 'mark_requires_manual_review', false, false, [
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

        if ($this->graphState->syncCheckpointMissing($event)) {
            $findings[] = $this->finding('sync_checkpoint_missing', 'warning', 'Conta do evento ainda nao possui checkpoint de sincronizacao local.', 'run_range_sync', $this->eventHasRangeSyncContext($event), $this->eventHasRangeSyncContext($event), [
                'calendar_account_id' => $event->getAttribute('calendar_account_id'),
            ]);
        }

        $lastAccountJob = $this->graphState->lastAccountSyncJob($event);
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
            $autoRepairable = $findingCode === 'sync_checkpoint_expired' && $this->graphState->hasNoActiveAccountSyncJob((string) $event->getAttribute('calendar_account_id'));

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

    public function eventHasRangeSyncContext(CalendarEventModel $event): bool
    {
        return is_string($event->getAttribute('calendar_account_id'))
            && $this->graphState->eventHasRangeSyncContext($event);
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     */
    private function appendStaleJobFindings(array &$findings, Collection $jobs): void
    {
        foreach ($jobs as $job) {
            $status = (string) $job->getAttribute('status');

            if (! in_array($status, ['pending', 'processing', 'retrying'], true) || ! $this->graphState->isStale($job)) {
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
