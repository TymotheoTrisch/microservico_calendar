<?php

namespace App\Application\Services;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;

class EventTelemetryService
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
    ];

    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly CanonicalCalendarEventMapper $calendarEventMapper,
        private readonly EventPublicationResolver $publicationResolver,
        private readonly EventPublicationDiagnosticsResolver $publicationDiagnosticsResolver,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
        private readonly CalendarEventReconciliationService $reconciliationService,
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function telemetry(
        string $eventId,
        AuthenticatedConsumer $consumer,
        int $limit = 20,
        bool $includePayload = false,
        bool $includeAudit = true,
        bool $includeErrors = true,
    ): array {
        $limit = max(1, min(100, $limit));
        $event = $this->calendarEventRepository->findByIdIncludingDeleted($eventId);
        $eventLink = $event !== null ? $this->eventLink($eventId) : null;

        if ($event === null || ! $this->isCalendarGlobalTelemetryEvent($event->sourceSystem, $eventLink)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        if (! $this->consumerAuthorizationService->canAccessEvent($consumer, $event)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        return $this->buildTelemetry($event, $eventLink, $limit, $includePayload, $includeAudit, $includeErrors);
    }

    /**
     * @return array<string, mixed>
     */
    public function telemetryForAdmin(
        string $eventId,
        int $limit = 20,
        bool $includePayload = false,
        bool $includeAudit = true,
        bool $includeErrors = true,
    ): array {
        $event = $this->calendarEventRepository->findByIdIncludingDeleted($eventId);

        if ($event === null || ! $this->calendarAccess->canReadEvent($eventId)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        return $this->buildTelemetry($event, $this->eventLink($eventId), $limit, $includePayload, $includeAudit, $includeErrors);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTelemetry(
        \App\Domain\CalendarEvent\Entities\CalendarEvent $event,
        ?EventLinkModel $eventLink,
        int $limit,
        bool $includePayload,
        bool $includeAudit,
        bool $includeErrors,
    ): array {
        $limit = max(1, min(100, $limit));
        $eventId = $event->id;
        $canonical = $this->publicationDiagnosticsResolver->attachToCanonicalEvent(
            $this->publicationResolver->attachToCanonicalEvent(
                $this->calendarEventMapper->fromDomain($event),
            ),
        );
        $syncJobs = $this->syncJobs($eventId, $limit);
        $integrationErrors = $includeErrors ? $this->integrationErrors($eventId, $limit) : collect();
        $auditLogs = $includeAudit ? $this->auditLogs($eventId, $limit) : collect();

        $eventPayload = [
            'id' => $canonical->id,
            'source_system' => $canonical->sourceSystem,
            'event_type' => $canonical->eventType,
            'status' => $canonical->status,
            'owner_email' => $canonical->ownerEmail,
            'calendar_account_id' => $canonical->calendarAccountId,
            'title' => $canonical->title,
            'starts_at' => $canonical->startsAt,
            'ends_at' => $canonical->endsAt,
            'timezone' => $canonical->timezone,
            'created_at' => $this->formatDate($canonical->createdAt),
            'updated_at' => $this->formatDate($canonical->updatedAt),
            'deleted_at' => $this->formatDate($canonical->deletedAt),
        ];
        $jobsPayload = $syncJobs
            ->map(fn (SyncJobModel $job): array => $this->mapSyncJob($job, $includePayload))
            ->values()
            ->all();
        $errorsPayload = $integrationErrors
            ->map(fn (IntegrationErrorModel $error): array => $this->mapIntegrationError($error, $includePayload))
            ->values()
            ->all();
        $auditPayload = $auditLogs
            ->map(fn (AuditLogModel $auditLog): array => $this->mapAuditLog($auditLog, $includePayload))
            ->values()
            ->all();
        $reconciliation = $this->reconciliationService->summarizeEvent($eventId);

        return [
            'event' => $eventPayload,
            'publication' => $canonical->publication,
            'publication_diagnostics' => $canonical->publicationDiagnostics,
            'reconciliation' => $reconciliation,
            'event_link' => $eventLink !== null ? $this->mapEventLink($eventLink) : null,
            'sync_jobs' => $jobsPayload,
            'integration_errors' => $errorsPayload,
            'audit_logs' => $auditPayload,
            'timeline' => $this->timeline($eventPayload, $eventLink, $syncJobs->all(), $integrationErrors->all(), $auditLogs->all()),
            'summary' => $this->summary($canonical->publicationDiagnostics, $eventPayload, $eventLink, $syncJobs->all(), $integrationErrors->all()),
        ];
    }

    private function eventLink(string $eventId): ?EventLinkModel
    {
        return EventLinkModel::query()
            ->where('calendar_event_id', $eventId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();
    }

    private function isCalendarGlobalTelemetryEvent(string $sourceSystem, ?EventLinkModel $eventLink): bool
    {
        if ($sourceSystem === 'calendar_global') {
            return true;
        }

        return $sourceSystem === 'microsoft_graph' && $eventLink !== null;
    }

    /**
     * @return \Illuminate\Support\Collection<int, SyncJobModel>
     */
    private function syncJobs(string $eventId, int $limit): \Illuminate\Support\Collection
    {
        return SyncJobModel::query()
            ->where('provider', 'microsoft_graph')
            ->whereIn('job_type', $this->calendarGlobalGraphJobTypes)
            ->where(function ($query) use ($eventId): void {
                $query
                    ->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, IntegrationErrorModel>
     */
    private function integrationErrors(string $eventId, int $limit): \Illuminate\Support\Collection
    {
        return IntegrationErrorModel::query()
            ->where('provider', 'microsoft_graph')
            ->where('entity_type', 'calendar_event')
            ->where('entity_id', $eventId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, AuditLogModel>
     */
    private function auditLogs(string $eventId, int $limit): \Illuminate\Support\Collection
    {
        return AuditLogModel::query()
            ->where('entity_type', 'calendar_event')
            ->where('entity_id', $eventId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEventLink(EventLinkModel $eventLink): array
    {
        return [
            'provider' => $eventLink->getAttribute('provider'),
            'provider_event_id' => $eventLink->getAttribute('provider_event_id'),
            'link_status' => $eventLink->getAttribute('link_status'),
            'last_synced_at' => $this->formatDate($eventLink->getAttribute('last_synced_at')),
            'created_at' => $this->formatDate($eventLink->getAttribute('created_at')),
            'updated_at' => $this->formatDate($eventLink->getAttribute('updated_at')),
            'deleted_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSyncJob(SyncJobModel $job, bool $includePayload): array
    {
        return [
            'id' => $job->getAttribute('id'),
            'job_type' => $job->getAttribute('job_type'),
            'status' => $job->getAttribute('status'),
            'queue' => $job->getAttribute('queue'),
            'attempts' => $job->getAttribute('attempts'),
            'error_code' => $job->getAttribute('error_code'),
            'error_message' => $this->sanitizeString($job->getAttribute('error_message')),
            'created_at' => $this->formatDate($job->getAttribute('created_at')),
            'updated_at' => $this->formatDate($job->getAttribute('updated_at')),
            'started_at' => $this->formatDate($job->getAttribute('started_at')),
            'completed_at' => $this->formatDate($job->getAttribute('finished_at')),
            'payload' => $this->payloadForResponse($job->getAttribute('payload'), $includePayload),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapIntegrationError(IntegrationErrorModel $error, bool $includePayload): array
    {
        return [
            'id' => $error->getAttribute('id'),
            'operation' => $error->getAttribute('operation_type'),
            'error_code' => $error->getAttribute('error_code'),
            'error_message' => $this->sanitizeString($error->getAttribute('error_message')),
            'retryable' => (bool) $error->getAttribute('retryable'),
            'created_at' => $this->formatDate($error->getAttribute('created_at')),
            'context' => $this->payloadForResponse($error->getAttribute('payload'), $includePayload),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAuditLog(AuditLogModel $auditLog, bool $includePayload): array
    {
        return [
            'id' => $auditLog->getAttribute('id'),
            'operation' => $auditLog->getAttribute('operation_type'),
            'actor' => $auditLog->getAttribute('source_system'),
            'source_system' => $auditLog->getAttribute('source_system'),
            'created_at' => $this->formatDate($auditLog->getAttribute('created_at')),
            'metadata' => $this->payloadForResponse($auditLog->getAttribute('metadata'), $includePayload),
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<int, SyncJobModel>  $jobs
     * @param  array<int, IntegrationErrorModel>  $errors
     * @param  array<int, AuditLogModel>  $auditLogs
     * @return array<int, array<string, mixed>>
     */
    private function timeline(array $event, ?EventLinkModel $eventLink, array $jobs, array $errors, array $auditLogs): array
    {
        $items = [
            $this->timelineItem($event['created_at'] ?? null, 'event_created', 'info', 'Event created', 'Calendar event was created locally.', (string) $event['id']),
            $this->timelineItem($event['updated_at'] ?? null, 'event_updated', 'info', 'Event updated', 'Calendar event was last updated locally.', (string) $event['id']),
        ];

        if (($event['deleted_at'] ?? null) !== null) {
            $items[] = $this->timelineItem($event['deleted_at'], 'event_deleted', 'warning', 'Event deleted', 'Calendar event was soft-deleted locally.', (string) $event['id']);
        }

        if ($eventLink !== null) {
            $items[] = $this->timelineItem($eventLink->getAttribute('created_at'), 'graph_link_created', 'info', 'Graph link created', 'Microsoft Graph event link was persisted.', (string) $eventLink->getAttribute('id'));
            $items[] = $this->timelineItem($eventLink->getAttribute('updated_at'), 'graph_link_updated', 'info', 'Graph link updated', 'Microsoft Graph event link was updated.', (string) $eventLink->getAttribute('id'), [
                'link_status' => $eventLink->getAttribute('link_status'),
            ]);

            if ((string) $eventLink->getAttribute('link_status') === 'deleted') {
                $items[] = $this->timelineItem($eventLink->getAttribute('updated_at'), 'graph_link_deleted', 'warning', 'Graph link marked deleted', 'Microsoft Graph event link was marked deleted locally.', (string) $eventLink->getAttribute('id'));
            }
        }

        foreach ($jobs as $job) {
            $items[] = $this->timelineItem($job->getAttribute('created_at'), 'graph_job_created', 'info', 'Graph job created', (string) $job->getAttribute('job_type'), (string) $job->getAttribute('id'));

            if ($job->getAttribute('started_at') !== null) {
                $items[] = $this->timelineItem($job->getAttribute('started_at'), 'graph_job_processing', 'info', 'Graph job processing', (string) $job->getAttribute('job_type'), (string) $job->getAttribute('id'));
            }

            if ((string) $job->getAttribute('status') === 'completed') {
                $items[] = $this->timelineItem($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'), 'graph_job_completed', 'info', 'Graph job completed', (string) $job->getAttribute('job_type'), (string) $job->getAttribute('id'));
            }

            if ((string) $job->getAttribute('status') === 'failed') {
                $items[] = $this->timelineItem($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'), 'graph_job_failed', 'error', 'Graph job failed', $this->sanitizeString($job->getAttribute('error_message')) ?? 'Graph job failed.', (string) $job->getAttribute('id'), [
                    'error_code' => $job->getAttribute('error_code'),
                ]);
            }
        }

        foreach ($errors as $error) {
            $items[] = $this->timelineItem($error->getAttribute('occurred_at') ?? $error->getAttribute('created_at'), 'integration_error', 'error', 'Integration error', $this->sanitizeString($error->getAttribute('error_message')) ?? 'Integration error persisted.', (string) $error->getAttribute('id'), [
                'operation' => $error->getAttribute('operation_type'),
                'error_code' => $error->getAttribute('error_code'),
            ]);
        }

        foreach ($auditLogs as $auditLog) {
            $severity = (string) $auditLog->getAttribute('status') === 'failed' ? 'error' : 'info';
            $items[] = $this->timelineItem($auditLog->getAttribute('created_at'), 'audit_log', $severity, 'Audit log recorded', (string) $auditLog->getAttribute('operation_type'), (string) $auditLog->getAttribute('id'), [
                'status' => $auditLog->getAttribute('status'),
            ]);
        }

        $items = array_values(array_filter($items));
        usort($items, static fn (array $a, array $b): int => strcmp((string) $b['timestamp'], (string) $a['timestamp']));

        return $items;
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array<string, mixed>|null
     */
    private function timelineItem(
        mixed $timestamp,
        string $type,
        string $severity,
        string $title,
        string $description,
        string $referenceId,
        ?array $metadata = null,
    ): ?array {
        $formattedTimestamp = $this->formatDate($timestamp);

        if ($formattedTimestamp === null) {
            return null;
        }

        return [
            'timestamp' => $formattedTimestamp,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'reference_id' => $referenceId,
            'metadata' => $this->objectPayload($this->sanitizeArray($metadata ?? [])),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $diagnostics
     * @param  array<string, mixed>  $event
     * @param  array<int, SyncJobModel>  $jobs
     * @param  array<int, IntegrationErrorModel>  $errors
     * @return array<string, mixed>
     */
    private function summary(?array $diagnostics, array $event, ?EventLinkModel $eventLink, array $jobs, array $errors): array
    {
        $activeGraphLink = $eventLink !== null && in_array((string) $eventLink->getAttribute('link_status'), ['linked', 'updated'], true);
        $pendingOperation = in_array((string) ($diagnostics['operation_state'] ?? ''), ['pending', 'processing'], true)
            || count(array_filter($jobs, static fn (SyncJobModel $job): bool => in_array((string) $job->getAttribute('status'), ['pending', 'processing'], true))) > 0;
        $failedOperation = in_array((string) ($diagnostics['operation_state'] ?? ''), ['failed', 'retrying'], true)
            || count(array_filter($jobs, static fn (SyncJobModel $job): bool => (string) $job->getAttribute('status') === 'failed')) > 0;

        return [
            'current_state' => $diagnostics['operation_state'] ?? $diagnostics['state'] ?? $event['status'] ?? null,
            'has_active_graph_link' => $activeGraphLink,
            'has_pending_operation' => $pendingOperation,
            'has_failed_operation' => $failedOperation,
            'last_success_at' => $diagnostics['last_success_at'] ?? $this->latestCompletedAt($jobs),
            'last_failure_at' => $this->latestFailureAt($jobs, $errors),
            'recommended_action' => $this->recommendedAction($event, $diagnostics, $activeGraphLink, $pendingOperation, $failedOperation, $jobs),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $diagnostics
     * @param  array<int, SyncJobModel>  $jobs
     */
    private function recommendedAction(array $event, ?array $diagnostics, bool $activeGraphLink, bool $pendingOperation, bool $failedOperation, array $jobs): string
    {
        if (($event['deleted_at'] ?? null) !== null || ($diagnostics['state'] ?? null) === 'deleted') {
            return 'event_already_deleted';
        }

        if ($pendingOperation) {
            return 'wait_for_worker';
        }

        if ($failedOperation && count(array_filter($jobs, static fn (SyncJobModel $job): bool => (string) $job->getAttribute('status') === 'failed')) > 0) {
            return 'reprocess_failed_job';
        }

        if (! $activeGraphLink && ($diagnostics['graph_link_status'] ?? null) === 'missing') {
            return 'repair_missing_graph_link';
        }

        if ($failedOperation) {
            return 'check_publication_error';
        }

        if (($diagnostics['state'] ?? null) === 'not_applicable') {
            return 'run_range_sync';
        }

        return 'none';
    }

    /**
     * @param  array<int, SyncJobModel>  $jobs
     */
    private function latestCompletedAt(array $jobs): ?string
    {
        foreach ($jobs as $job) {
            if ((string) $job->getAttribute('status') !== 'completed') {
                continue;
            }

            return $this->formatDate($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'));
        }

        return null;
    }

    /**
     * @param  array<int, SyncJobModel>  $jobs
     * @param  array<int, IntegrationErrorModel>  $errors
     */
    private function latestFailureAt(array $jobs, array $errors): ?string
    {
        foreach ($jobs as $job) {
            if ((string) $job->getAttribute('status') === 'failed') {
                return $this->formatDate($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'));
            }
        }

        return $errors !== [] ? $this->formatDate($errors[0]->getAttribute('occurred_at') ?? $errors[0]->getAttribute('created_at')) : null;
    }

    private function payloadForResponse(mixed $payload, bool $includePayload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $sanitized = $this->sanitizeArray($payload);

        if ($includePayload) {
            return $sanitized;
        }

        $summaryKeys = [
            'event_id',
            'calendar_event_id',
            'calendar_account_id',
            'owner_email',
            'provider_event_id',
            'operation',
            'sync_job_id',
        ];
        $summary = [];

        foreach ($summaryKeys as $key) {
            if (array_key_exists($key, $sanitized)) {
                $summary[$key] = $sanitized[$key];
            }
        }

        return $summary;
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return array<string, mixed>|object
     */
    private function objectPayload(array $payload): array|object
    {
        return $payload === [] ? (object) [] : $payload;
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    private function sanitizeArray(array $payload): array
    {
        return $this->sensitiveDataSanitizer->maskArray($payload) ?? [];
    }

    private function sanitizeString(mixed $value): ?string
    {
        return is_string($value) ? $this->sensitiveDataSanitizer->sanitizeMessage($value) : null;
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }
}
