<?php

namespace App\Application\Services;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;

final class EventTelemetryTimelineBuilder
{
    public function __construct(
        private readonly EventTelemetryPayloadSanitizer $payloadSanitizer,
        private readonly EventTelemetryMapper $mapper,
    ) {
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<int, SyncJobModel>  $jobs
     * @param  array<int, IntegrationErrorModel>  $errors
     * @param  array<int, AuditLogModel>  $auditLogs
     * @return array<int, array<string, mixed>>
     */
    public function build(array $event, ?EventLinkModel $eventLink, array $jobs, array $errors, array $auditLogs): array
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
                $items[] = $this->timelineItem($job->getAttribute('finished_at') ?? $job->getAttribute('updated_at'), 'graph_job_failed', 'error', 'Graph job failed', $this->payloadSanitizer->sanitizeString($job->getAttribute('error_message')) ?? 'Graph job failed.', (string) $job->getAttribute('id'), [
                    'error_code' => $job->getAttribute('error_code'),
                ]);
            }
        }

        foreach ($errors as $error) {
            $items[] = $this->timelineItem($error->getAttribute('occurred_at') ?? $error->getAttribute('created_at'), 'integration_error', 'error', 'Integration error', $this->payloadSanitizer->sanitizeString($error->getAttribute('error_message')) ?? 'Integration error persisted.', (string) $error->getAttribute('id'), [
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
        $formattedTimestamp = $this->mapper->formatDate($timestamp);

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
            'metadata' => $this->payloadSanitizer->objectPayload($this->payloadSanitizer->sanitizeArray($metadata ?? [])),
        ];
    }
}
