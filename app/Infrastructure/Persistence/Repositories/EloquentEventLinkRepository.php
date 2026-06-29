<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Domain\CalendarEvent\Entities\EventLink;
use App\Infrastructure\Persistence\Mappers\EventLinkModelMapper;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use Illuminate\Support\Str;

class EloquentEventLinkRepository implements EventLinkRepositoryInterface
{
    public function __construct(
        private readonly EventLinkModelMapper $mapper,
    ) {
    }

    public function findByEventAndProvider(string $calendarEventId, string $provider): ?EventLink
    {
        $model = EventLinkModel::query()
            ->where('calendar_event_id', $calendarEventId)
            ->where('provider', $provider)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByProviderEventId(string $provider, string $providerEventId): ?EventLink
    {
        $model = EventLinkModel::query()
            ->where('provider', $provider)
            ->where('provider_event_id', $providerEventId)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByEventIdsAndProvider(array $calendarEventIds, string $provider): array
    {
        if ($calendarEventIds === []) {
            return [];
        }

        return EventLinkModel::query()
            ->where('provider', $provider)
            ->whereIn('calendar_event_id', $calendarEventIds)
            ->get()
            ->map(fn (EventLinkModel $model): EventLink => $this->mapper->toDomain($model))
            ->all();
    }

    public function upsert(
        string $calendarEventId,
        string $provider,
        string $providerEventId,
        string $linkStatus,
        ?string $lastSyncedAt = null,
    ): EventLink {
        $model = EventLinkModel::query()
            ->where('provider', $provider)
            ->where('provider_event_id', $providerEventId)
            ->first();

        if ($model === null) {
            $model = EventLinkModel::query()
                ->where('calendar_event_id', $calendarEventId)
                ->where('provider', $provider)
                ->first();
        }

        if ($model === null) {
            $model = new EventLinkModel();
            $model->id = (string) Str::uuid();
            $model->provider = $provider;
        }

        $model->calendar_event_id = $calendarEventId;
        $model->provider_event_id = $providerEventId;
        $model->link_status = $linkStatus;
        $model->last_synced_at = $lastSyncedAt;
        $model->save();
        $model->refresh();

        return $this->mapper->toDomain($model);
    }
}
