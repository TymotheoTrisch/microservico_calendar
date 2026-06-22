<?php

namespace App\Application\Services;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;

final class EventTelemetryMapper
{
    public function __construct(
        private readonly EventTelemetryPayloadSanitizer $payloadSanitizer,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function mapEventLink(EventLinkModel $eventLink): array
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
    public function mapSyncJob(SyncJobModel $job, bool $includePayload): array
    {
        return [
            'id' => $job->getAttribute('id'),
            'job_type' => $job->getAttribute('job_type'),
            'status' => $job->getAttribute('status'),
            'queue' => $job->getAttribute('queue'),
            'attempts' => $job->getAttribute('attempts'),
            'error_code' => $job->getAttribute('error_code'),
            'error_message' => $this->payloadSanitizer->sanitizeString($job->getAttribute('error_message')),
            'created_at' => $this->formatDate($job->getAttribute('created_at')),
            'updated_at' => $this->formatDate($job->getAttribute('updated_at')),
            'started_at' => $this->formatDate($job->getAttribute('started_at')),
            'completed_at' => $this->formatDate($job->getAttribute('finished_at')),
            'payload' => $this->payloadSanitizer->payloadForResponse($job->getAttribute('payload'), $includePayload),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapIntegrationError(IntegrationErrorModel $error, bool $includePayload): array
    {
        return [
            'id' => $error->getAttribute('id'),
            'operation' => $error->getAttribute('operation_type'),
            'error_code' => $error->getAttribute('error_code'),
            'error_message' => $this->payloadSanitizer->sanitizeString($error->getAttribute('error_message')),
            'retryable' => (bool) $error->getAttribute('retryable'),
            'created_at' => $this->formatDate($error->getAttribute('created_at')),
            'context' => $this->payloadSanitizer->payloadForResponse($error->getAttribute('payload'), $includePayload),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapAuditLog(AuditLogModel $auditLog, bool $includePayload): array
    {
        return [
            'id' => $auditLog->getAttribute('id'),
            'operation' => $auditLog->getAttribute('operation_type'),
            'actor' => $auditLog->getAttribute('source_system'),
            'source_system' => $auditLog->getAttribute('source_system'),
            'created_at' => $this->formatDate($auditLog->getAttribute('created_at')),
            'metadata' => $this->payloadSanitizer->payloadForResponse($auditLog->getAttribute('metadata'), $includePayload),
        ];
    }

    public function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }
}
