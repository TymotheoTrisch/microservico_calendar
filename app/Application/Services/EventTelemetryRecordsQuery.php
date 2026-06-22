<?php

namespace App\Application\Services;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Support\Collection;

final class EventTelemetryRecordsQuery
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

    public function eventLink(string $eventId): ?EventLinkModel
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
    public function syncJobs(string $eventId, int $limit): Collection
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
     * @return Collection<int, IntegrationErrorModel>
     */
    public function integrationErrors(string $eventId, int $limit): Collection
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
     * @return Collection<int, AuditLogModel>
     */
    public function auditLogs(string $eventId, int $limit): Collection
    {
        return AuditLogModel::query()
            ->where('entity_type', 'calendar_event')
            ->where('entity_id', $eventId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }
}
