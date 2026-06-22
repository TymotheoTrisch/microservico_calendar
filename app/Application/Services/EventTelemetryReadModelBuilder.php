<?php

namespace App\Application\Services;

use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;

final class EventTelemetryReadModelBuilder
{
    public function __construct(
        private readonly CanonicalCalendarEventMapper $calendarEventMapper,
        private readonly EventPublicationResolver $publicationResolver,
        private readonly EventPublicationDiagnosticsResolver $publicationDiagnosticsResolver,
        private readonly CalendarEventReconciliationService $reconciliationService,
        private readonly EventTelemetryRecordsQuery $recordsQuery,
        private readonly EventTelemetryMapper $mapper,
        private readonly EventTelemetryTimelineBuilder $timelineBuilder,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(
        CalendarEvent $event,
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
        $syncJobs = $this->recordsQuery->syncJobs($eventId, $limit);
        $integrationErrors = $includeErrors ? $this->recordsQuery->integrationErrors($eventId, $limit) : collect();
        $auditLogs = $includeAudit ? $this->recordsQuery->auditLogs($eventId, $limit) : collect();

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
            'created_at' => $this->mapper->formatDate($canonical->createdAt),
            'updated_at' => $this->mapper->formatDate($canonical->updatedAt),
            'deleted_at' => $this->mapper->formatDate($canonical->deletedAt),
        ];
        $jobsPayload = $syncJobs
            ->map(fn (SyncJobModel $job): array => $this->mapper->mapSyncJob($job, $includePayload))
            ->values()
            ->all();
        $errorsPayload = $integrationErrors
            ->map(fn (IntegrationErrorModel $error): array => $this->mapper->mapIntegrationError($error, $includePayload))
            ->values()
            ->all();
        $auditPayload = $auditLogs
            ->map(fn ($auditLog): array => $this->mapper->mapAuditLog($auditLog, $includePayload))
            ->values()
            ->all();
        $reconciliation = $this->reconciliationService->summarizeEvent($eventId);

        return [
            'event' => $eventPayload,
            'publication' => $canonical->publication,
            'publication_diagnostics' => $canonical->publicationDiagnostics,
            'reconciliation' => $reconciliation,
            'event_link' => $eventLink !== null ? $this->mapper->mapEventLink($eventLink) : null,
            'sync_jobs' => $jobsPayload,
            'integration_errors' => $errorsPayload,
            'audit_logs' => $auditPayload,
            'timeline' => $this->timelineBuilder->build($eventPayload, $eventLink, $syncJobs->all(), $integrationErrors->all(), $auditLogs->all()),
            'summary' => $this->summary($canonical->publicationDiagnostics, $eventPayload, $eventLink, $syncJobs->all(), $integrationErrors->all()),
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

            return $this->mapper->formatDate($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'));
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
                return $this->mapper->formatDate($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'));
            }
        }

        return $errors !== [] ? $this->mapper->formatDate($errors[0]->getAttribute('occurred_at') ?? $errors[0]->getAttribute('created_at')) : null;
    }
}
