<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Support\Exceptions\CalendarEventNotFoundException;

final class AdminEventDetailQuery
{
    public function __construct(
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly AdminEventCanonicalMapper $canonical,
        private readonly AdminEventReadModelMapper $mapper,
        private readonly AdminEventRelatedRecordsQuery $relatedRecords,
        private readonly AdminEventSummaryBuilder $summary,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $eventId): array
    {
        $model = CalendarEventModel::withTrashed()->find($eventId);

        if (! $model instanceof CalendarEventModel || ! $this->calendarAccess->canReadEvent($eventId)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $event = $this->canonical->fromModel($model);
        $eventLink = $this->relatedRecords->eventLink($eventId);
        $latestSyncJob = $this->relatedRecords->latestSyncJob($eventId, $event);
        $latestAccountSyncJob = $this->relatedRecords->latestAccountSyncJob($event);
        $latestIntegrationError = $this->relatedRecords->latestIntegrationError($eventId, $event);
        $latestAuditLog = $this->relatedRecords->latestAuditLog($eventId, $event);

        return [
            'event' => $this->mapper->fullEventFromModel($model, $event),
            'publication' => $event->publication,
            'publication_diagnostics' => $event->publicationDiagnostics,
            'event_link' => $eventLink !== null ? $this->mapper->eventLink($eventLink) : null,
            'latest_sync_job' => $latestSyncJob !== null ? $this->mapper->syncJob($latestSyncJob) : null,
            'latest_account_sync_job' => $latestAccountSyncJob !== null ? $this->mapper->syncJob($latestAccountSyncJob) : null,
            'latest_integration_error' => $latestIntegrationError !== null ? $this->mapper->integrationError($latestIntegrationError) : null,
            'latest_audit_log' => $latestAuditLog !== null ? $this->mapper->auditLog($latestAuditLog) : null,
            'summary' => $this->summary->summary($event->publicationDiagnostics, $event, $eventLink, $latestSyncJob, $latestIntegrationError, $latestAccountSyncJob),
        ];
    }
}
