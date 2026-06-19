<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;

final class AdminEventRelatedRecordsQuery
{
    public function eventLink(string $eventId): ?EventLinkModel
    {
        return EventLinkModel::query()
            ->where('calendar_event_id', $eventId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();
    }

    public function latestSyncJob(string $eventId, object $event): ?SyncJobModel
    {
        $accountId = (string) ($event->calendarAccountId ?? '');
        $providerEventId = (string) ($event->externalReference ?? '');

        return SyncJobModel::query()
            ->where(function (Builder $query) use ($eventId, $accountId, $providerEventId): void {
                $query
                    ->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);

                if ($accountId !== '') {
                    $query->orWhere('calendar_account_id', $accountId)
                        ->orWhere('payload->calendar_account_id', $accountId);
                }

                if ($providerEventId !== '') {
                    $query->orWhere('payload->provider_event_id', $providerEventId);
                }
            })
            ->where('status', '!=', 'superseded')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    public function latestAccountSyncJob(object $event): ?SyncJobModel
    {
        $accountId = (string) ($event->calendarAccountId ?? '');

        if ($accountId === '') {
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

    public function latestIntegrationError(string $eventId, object $event): ?IntegrationErrorModel
    {
        $providerEventId = (string) ($event->externalReference ?? '');

        return IntegrationErrorModel::query()
            ->where(function (Builder $query) use ($eventId, $providerEventId): void {
                $query
                    ->where(fn (Builder $inner) => $inner->where('entity_type', 'calendar_event')->where('entity_id', $eventId))
                    ->orWhere('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);

                if ($providerEventId !== '') {
                    $query->orWhere('payload->provider_event_id', $providerEventId);
                }
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('created_at')
            ->first();
    }

    public function latestAuditLog(string $eventId, object $event): ?AuditLogModel
    {
        $accountId = (string) ($event->calendarAccountId ?? '');
        $providerEventId = (string) ($event->externalReference ?? '');

        return AuditLogModel::query()
            ->where(function (Builder $query) use ($eventId, $accountId, $providerEventId): void {
                $query->where(fn (Builder $inner) => $inner->where('entity_type', 'calendar_event')->where('entity_id', $eventId))
                    ->orWhere('metadata->event_id', $eventId)
                    ->orWhere('metadata->calendar_event_id', $eventId);

                if ($accountId !== '') {
                    $query->orWhere(fn (Builder $inner) => $inner->where('entity_type', 'calendar_account')->where('entity_id', $accountId))
                        ->orWhere('metadata->calendar_account_id', $accountId);
                }

                if ($providerEventId !== '') {
                    $query->orWhere('metadata->provider_event_id', $providerEventId);
                }
            })
            ->orderByDesc('created_at')
            ->first();
    }
}
