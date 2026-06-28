<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;

final class AdminEventReadModelMapper
{
    public function __construct(
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listItem(object $event): array
    {
        $diagnostics = $event->publicationDiagnostics ?? [];

        return [
            'id' => $event->id,
            'owner_email' => $event->ownerEmail,
            'calendar_account_id' => $event->calendarAccountId,
            'source_system' => $event->sourceSystem,
            'title' => $event->title,
            'starts_at' => $event->startsAt,
            'ends_at' => $event->endsAt,
            'timezone' => $event->timezone,
            'is_all_day' => (bool) $event->isAllDay,
            'status' => $event->status,
            'deleted_at' => $event->deletedAt,
            'team_code' => $event->teamCode,
            'team_name' => $event->teamName,
            'sector_code' => $event->sectorCode,
            'sector_name' => $event->sectorName,
            'publication' => $event->publication,
            'publication_diagnostics' => [
                'state' => $diagnostics['state'] ?? null,
                'operation_state' => $diagnostics['operation_state'] ?? null,
                'operation_type' => $diagnostics['operation_type'] ?? null,
                'error_code' => $diagnostics['error_code'] ?? $diagnostics['operation_error_code'] ?? null,
                'retryable' => $diagnostics['retryable'] ?? $diagnostics['operation_retryable'] ?? null,
                'flags' => $diagnostics['flags'] ?? [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fullEvent(object $event): array
    {
        return [
            ...$this->listItem($event),
            'description' => $event->description,
            'authority' => $event->authority,
            'is_all_day' => $event->isAllDay,
            'idempotency_key' => $event->idempotencyKey,
            'external_reference' => $event->externalReference,
            'metadata' => $this->sensitiveDataSanitizer->maskArray($event->metadata),
            'location' => $this->sensitiveDataSanitizer->maskArray($event->location),
            'locations' => $this->sensitiveDataSanitizer->maskArray(['items' => $event->locations])['items'] ?? [],
            'attendees' => $this->sensitiveDataSanitizer->maskArray(['items' => $event->attendees])['items'] ?? [],
            'organizer' => $this->sensitiveDataSanitizer->maskArray($event->organizer),
            'response_status' => $this->sensitiveDataSanitizer->maskArray($event->responseStatus),
            'created_at' => $this->formatDate($event->createdAt),
            'updated_at' => $this->formatDate($event->updatedAt),
            'organization_resolution_status' => $event->organizationResolutionStatus,
            'leader_email' => $event->leaderEmail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fullEventFromModel(CalendarEventModel $model, object $event): array
    {
        return [
            ...$this->sensitiveDataSanitizer->maskArray($this->normalizeModelAttributes($model)),
            ...$this->fullEvent($event),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function eventLink(EventLinkModel $eventLink): array
    {
        return [
            'provider' => $eventLink->getAttribute('provider'),
            'provider_event_id' => $eventLink->getAttribute('provider_event_id'),
            'link_status' => $eventLink->getAttribute('link_status'),
            'last_synced_at' => $this->formatDate($eventLink->getAttribute('last_synced_at')),
            'created_at' => $this->formatDate($eventLink->getAttribute('created_at')),
            'updated_at' => $this->formatDate($eventLink->getAttribute('updated_at')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function syncJob(SyncJobModel $job): array
    {
        return [
            'id' => $job->getAttribute('id'),
            'job_type' => $job->getAttribute('job_type'),
            'status' => $job->getAttribute('status'),
            'queue' => $job->getAttribute('queue'),
            'attempts' => $job->getAttribute('attempts'),
            'error_code' => $job->getAttribute('error_code'),
            'error_message' => $this->sensitiveDataSanitizer->sanitizeMessage($job->getAttribute('error_message')),
            'created_at' => $this->formatDate($job->getAttribute('created_at')),
            'updated_at' => $this->formatDate($job->getAttribute('updated_at')),
            'started_at' => $this->formatDate($job->getAttribute('started_at')),
            'completed_at' => $this->formatDate($job->getAttribute('finished_at')),
            'payload' => $this->sensitiveDataSanitizer->maskArray($job->getAttribute('payload')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function integrationError(IntegrationErrorModel $error): array
    {
        return [
            'id' => $error->getAttribute('id'),
            'operation' => $error->getAttribute('operation_type'),
            'error_code' => $error->getAttribute('error_code'),
            'error_message' => $this->sensitiveDataSanitizer->sanitizeMessage($error->getAttribute('error_message')),
            'retryable' => (bool) $error->getAttribute('retryable'),
            'created_at' => $this->formatDate($error->getAttribute('created_at')),
            'context' => $this->sensitiveDataSanitizer->maskArray($error->getAttribute('payload')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function auditLog(AuditLogModel $auditLog): array
    {
        return [
            'id' => $auditLog->getAttribute('id'),
            'operation' => $auditLog->getAttribute('operation_type'),
            'actor' => $auditLog->getAttribute('source_system'),
            'status' => $auditLog->getAttribute('status'),
            'created_at' => $this->formatDate($auditLog->getAttribute('created_at')),
            'metadata' => $this->sensitiveDataSanitizer->maskArray($auditLog->getAttribute('metadata')),
        ];
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeModelAttributes(CalendarEventModel $model): array
    {
        $attributes = $model->attributesToArray();

        foreach ($attributes as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $attributes[$key] = $this->formatDate($value);
            }
        }

        return $attributes;
    }
}
