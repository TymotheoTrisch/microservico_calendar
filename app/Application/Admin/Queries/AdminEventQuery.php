<?php

namespace App\Application\Admin\Queries;

use App\Application\Services\CanonicalCalendarEventMapper;
use App\Application\Services\EventPublicationDiagnosticsResolver;
use App\Application\Services\EventPublicationResolver;
use App\Infrastructure\Persistence\Mappers\CalendarEventModelMapper;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Exceptions\CalendarEventNotFoundException;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class AdminEventQuery
{
    public function __construct(
        private readonly CalendarEventModelMapper $calendarEventModelMapper,
        private readonly CanonicalCalendarEventMapper $canonicalCalendarEventMapper,
        private readonly EventPublicationResolver $publicationResolver,
        private readonly EventPublicationDiagnosticsResolver $diagnosticsResolver,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $sort = (string) ($filters['sort'] ?? 'starts_at');
        $direction = (string) ($filters['direction'] ?? 'desc');

        $events = $this->query($filters)
            ->orderBy($sort, $direction)
            ->orderBy('updated_at', 'desc')
            ->orderBy('id')
            ->get()
            ->map(fn (CalendarEventModel $model) => $this->canonicalFromModel($model));

        $events = $this->filterByPublicationState($events, $filters);
        $total = $events->count();
        $items = $events
            ->slice(($page - 1) * $perPage, $perPage)
            ->values()
            ->map(fn ($event): array => $this->listItem($event))
            ->all();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $eventId): array
    {
        $model = CalendarEventModel::withTrashed()->find($eventId);

        if (! $model instanceof CalendarEventModel) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $event = $this->canonicalFromModel($model);
        $eventLink = $this->eventLink($eventId);
        $latestSyncJob = $this->latestSyncJob($eventId);
        $latestIntegrationError = $this->latestIntegrationError($eventId);
        $latestAuditLog = $this->latestAuditLog($eventId);

        return [
            'event' => $this->fullEvent($event),
            'publication' => $event->publication,
            'publication_diagnostics' => $event->publicationDiagnostics,
            'event_link' => $eventLink !== null ? $this->mapEventLink($eventLink) : null,
            'latest_sync_job' => $latestSyncJob !== null ? $this->mapSyncJob($latestSyncJob) : null,
            'latest_integration_error' => $latestIntegrationError !== null ? $this->mapIntegrationError($latestIntegrationError) : null,
            'latest_audit_log' => $latestAuditLog !== null ? $this->mapAuditLog($latestAuditLog) : null,
            'summary' => $this->summary($event->publicationDiagnostics, $event, $eventLink, $latestSyncJob, $latestIntegrationError),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CalendarEventModel>
     */
    private function query(array $filters): Builder
    {
        $query = CalendarEventModel::query();

        if (($filters['include_deleted'] ?? false) === true) {
            $query->withTrashed();
        }

        foreach ([
            'owner_email',
            'calendar_account_id',
            'source_system',
            'event_type',
            'status',
            'team_code',
            'sector_code',
            'organization_resolution_status',
        ] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        foreach ([
            'starts_at' => ['from' => 'starts_at_from', 'to' => 'starts_at_to'],
            'created_at' => ['from' => 'created_at_from', 'to' => 'created_at_to'],
            'updated_at' => ['from' => 'updated_at_from', 'to' => 'updated_at_to'],
        ] as $column => $keys) {
            if (isset($filters[$keys['from']])) {
                $query->where($column, '>=', $filters[$keys['from']]);
            }

            if (isset($filters[$keys['to']])) {
                $query->where($column, '<=', $filters[$keys['to']]);
            }
        }

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = mb_strtolower(trim((string) $filters['search']));
            $query->where(function (Builder $query) use ($search): void {
                $query
                    ->whereRaw('lower(title) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(owner_email) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(external_reference) like ?', ['%'.$search.'%']);
            });
        }

        return $query;
    }

    /**
     * @param  Collection<int, mixed>  $events
     * @param  array<string, mixed>  $filters
     * @return Collection<int, mixed>
     */
    private function filterByPublicationState(Collection $events, array $filters): Collection
    {
        if (! isset($filters['publication_state']) && ! isset($filters['operation_state'])) {
            return $events;
        }

        return $events
            ->filter(function ($event) use ($filters): bool {
                $diagnostics = $event->publicationDiagnostics ?? [];

                if (isset($filters['publication_state']) && ($diagnostics['state'] ?? null) !== $filters['publication_state']) {
                    return false;
                }

                if (isset($filters['operation_state']) && ($diagnostics['operation_state'] ?? null) !== $filters['operation_state']) {
                    return false;
                }

                return true;
            })
            ->values();
    }

    private function canonicalFromModel(CalendarEventModel $model): object
    {
        $domain = $this->calendarEventModelMapper->toDomain($model);
        $canonical = $this->canonicalCalendarEventMapper->fromDomain($domain);

        return $this->diagnosticsResolver->attachToCanonicalEvent(
            $this->publicationResolver->attachToCanonicalEvent($canonical),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function listItem(object $event): array
    {
        $diagnostics = $event->publicationDiagnostics ?? [];

        return [
            'id' => $event->id,
            'owner_email' => $event->ownerEmail,
            'calendar_account_id' => $event->calendarAccountId,
            'source_system' => $event->sourceSystem,
            'event_type' => $event->eventType,
            'title' => $event->title,
            'starts_at' => $event->startsAt,
            'ends_at' => $event->endsAt,
            'timezone' => $event->timezone,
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
    private function fullEvent(object $event): array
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
            'created_at' => $event->createdAt,
            'updated_at' => $event->updatedAt,
            'organization_resolution_status' => $event->organizationResolutionStatus,
            'leader_email' => $event->leaderEmail,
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

    private function latestSyncJob(string $eventId): ?SyncJobModel
    {
        return SyncJobModel::query()
            ->where(function (Builder $query) use ($eventId): void {
                $query
                    ->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    private function latestIntegrationError(string $eventId): ?IntegrationErrorModel
    {
        return IntegrationErrorModel::query()
            ->where('entity_type', 'calendar_event')
            ->where('entity_id', $eventId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('created_at')
            ->first();
    }

    private function latestAuditLog(string $eventId): ?AuditLogModel
    {
        return AuditLogModel::query()
            ->where('entity_type', 'calendar_event')
            ->where('entity_id', $eventId)
            ->orderByDesc('created_at')
            ->first();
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSyncJob(SyncJobModel $job): array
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
    private function mapIntegrationError(IntegrationErrorModel $error): array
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
    private function mapAuditLog(AuditLogModel $auditLog): array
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

    /**
     * @return array<string, mixed>
     */
    private function summary(?array $diagnostics, object $event, ?EventLinkModel $eventLink, ?SyncJobModel $job, ?IntegrationErrorModel $error): array
    {
        $activeGraphLink = $eventLink !== null && in_array((string) $eventLink->getAttribute('link_status'), ['linked', 'updated'], true);
        $pendingOperation = in_array((string) ($diagnostics['operation_state'] ?? ''), ['pending', 'processing'], true);
        $failedOperation = in_array((string) ($diagnostics['operation_state'] ?? ''), ['failed', 'retrying'], true)
            || $job?->getAttribute('status') === 'failed'
            || $error !== null;

        return [
            'current_state' => $diagnostics['operation_state'] ?? $diagnostics['state'] ?? $event->status,
            'has_active_graph_link' => $activeGraphLink,
            'has_pending_operation' => $pendingOperation,
            'has_failed_operation' => $failedOperation,
            'recommended_action' => $this->recommendedAction($event, $diagnostics, $activeGraphLink, $pendingOperation, $failedOperation, $job),
        ];
    }

    private function recommendedAction(object $event, ?array $diagnostics, bool $activeGraphLink, bool $pendingOperation, bool $failedOperation, ?SyncJobModel $job): string
    {
        if ($event->deletedAt !== null || ($diagnostics['state'] ?? null) === 'deleted') {
            return 'event_already_deleted';
        }

        if ($pendingOperation) {
            return 'wait_for_worker';
        }

        if ($failedOperation && $job !== null && (string) $job->getAttribute('status') === 'failed') {
            return 'reprocess_failed_job';
        }

        if (! $activeGraphLink && ($diagnostics['graph_link_status'] ?? null) === 'missing') {
            return 'repair_missing_graph_link';
        }

        return $failedOperation ? 'check_publication_error' : 'none';
    }

    private function formatDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format(DateTimeInterface::ATOM) : null;
    }
}
