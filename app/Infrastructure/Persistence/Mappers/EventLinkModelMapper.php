<?php

namespace App\Infrastructure\Persistence\Mappers;

use App\Domain\CalendarEvent\Entities\EventLink;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use DateTimeImmutable;

class EventLinkModelMapper
{
    public function toDomain(EventLinkModel $model): EventLink
    {
        return new EventLink(
            id: (string) $model->getAttribute('id'),
            calendarEventId: (string) $model->getAttribute('calendar_event_id'),
            provider: (string) $model->getAttribute('provider'),
            providerEventId: (string) $model->getAttribute('provider_event_id'),
            linkStatus: (string) $model->getAttribute('link_status'),
            lastSyncedAt: $model->getAttribute('last_synced_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('last_synced_at'))
                : null,
            createdAt: DateTimeImmutable::createFromInterface($model->getAttribute('created_at')),
            updatedAt: DateTimeImmutable::createFromInterface($model->getAttribute('updated_at')),
        );
    }
}
