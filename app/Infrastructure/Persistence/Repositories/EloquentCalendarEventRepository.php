<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Infrastructure\Persistence\Mappers\CalendarEventModelMapper;
use App\Infrastructure\Persistence\Models\CalendarEventModel;

class EloquentCalendarEventRepository implements CalendarEventRepositoryInterface
{
    public function __construct(
        private readonly CalendarEventModelMapper $mapper,
    ) {
    }

    public function create(CalendarEvent $event): CalendarEvent
    {
        $model = new CalendarEventModel();
        $model->forceFill($this->mapper->toPersistenceAttributes($event));
        $model->save();

        $model->refresh();

        return $this->mapper->toDomain($model);
    }

    public function update(CalendarEvent $event): CalendarEvent
    {
        $model = CalendarEventModel::query()->findOrFail($event->id);
        $model->forceFill($this->mapper->toPersistenceAttributes($event));
        $model->save();

        $model->refresh();

        return $this->mapper->toDomain($model);
    }

    public function findById(string $eventId): ?CalendarEvent
    {
        $model = CalendarEventModel::query()->find($eventId);

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByIdIncludingDeleted(string $eventId): ?CalendarEvent
    {
        $model = CalendarEventModel::withTrashed()->find($eventId);

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByIdempotencyKey(string $sourceSystem, string $idempotencyKey): ?CalendarEvent
    {
        $model = CalendarEventModel::query()
            ->where('source_system', $sourceSystem)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByIdempotencyKeyIncludingDeleted(string $sourceSystem, string $idempotencyKey): ?CalendarEvent
    {
        $model = CalendarEventModel::withTrashed()
            ->where('source_system', $sourceSystem)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByExternalReference(string $sourceSystem, string $externalReference): ?CalendarEvent
    {
        $model = CalendarEventModel::query()
            ->where('source_system', $sourceSystem)
            ->where('external_reference', $externalReference)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByCalendarAccountAndExternalReference(string $calendarAccountId, string $externalReference): ?CalendarEvent
    {
        $model = CalendarEventModel::query()
            ->where('calendar_account_id', $calendarAccountId)
            ->where('external_reference', $externalReference)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function softDelete(string $eventId): bool
    {
        $model = CalendarEventModel::query()->find($eventId);

        if ($model === null) {
            return false;
        }

        $model->delete();

        return true;
    }

    public function refreshOrganizationSnapshotForCalendarAccount(
        \App\Domain\CalendarAccount\Entities\CalendarAccount $calendarAccount
    ): int {
        return CalendarEventModel::query()
            ->where('calendar_account_id', $calendarAccount->id)
            ->update([
                'owner_email' => $calendarAccount->ownerEmail,
                'team_code' => $this->normalizeOrganizationCode($calendarAccount->teamCode),
                'team_name' => $calendarAccount->teamName,
                'sector_code' => $this->normalizeOrganizationCode($calendarAccount->sectorCode),
                'sector_name' => $calendarAccount->sectorName,
                'leader_email' => $calendarAccount->leaderEmail,
                'organization_resolution_status' => $calendarAccount->organizationResolutionStatus->value,
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array<int, CalendarEvent>
     */
    public function search(CalendarEventQueryFilters $filters): array
    {
        $query = CalendarEventModel::query();

        if ($filters->forceEmpty) {
            $query->whereRaw('1 = 0');
        }

        if ($filters->sourceSystem !== null) {
            $query->where('source_system', $filters->sourceSystem);
        }

        if ($filters->allowedSourceSystems !== []) {
            $query->whereIn('source_system', $filters->allowedSourceSystems);
        }

        if ($filters->eventType !== null) {
            $query->where('event_type', $filters->eventType->value);
        }

        if ($filters->status !== null) {
            $query->where('status', $filters->status->value);
        }

        if ($filters->calendarAccountId !== null) {
            $query->where('calendar_account_id', $filters->calendarAccountId);
        }

        if ($filters->ownerEmail !== null) {
            $query->where('owner_email', $filters->ownerEmail);
        }

        if ($filters->teamCode !== null) {
            $query->where('team_code', $filters->teamCode);
        }

        if ($filters->sectorCode !== null) {
            $query->where('sector_code', $filters->sectorCode);
        }

        if (
            $filters->allowedOwnerEmails !== []
            || $filters->allowedTeamCodes !== []
            || $filters->allowedSectorCodes !== []
        ) {
            $query->where(function ($query) use ($filters): void {
                if ($filters->allowedOwnerEmails !== []) {
                    $query->orWhereIn('owner_email', $filters->allowedOwnerEmails);
                }

                if ($filters->allowedTeamCodes !== []) {
                    $query->orWhereIn('team_code', $filters->allowedTeamCodes);
                }

                if ($filters->allowedSectorCodes !== []) {
                    $query->orWhereIn('sector_code', $filters->allowedSectorCodes);
                }
            });
        }

        if ($filters->startsAt !== null && $filters->endsAt !== null) {
            $query
                ->where('starts_at', '<', $filters->endsAt)
                ->where('ends_at', '>', $filters->startsAt);
        } elseif ($filters->startsAt !== null) {
            $query->where('ends_at', '>=', $filters->startsAt);
        } elseif ($filters->endsAt !== null) {
            $query->where('starts_at', '<=', $filters->endsAt);
        }

        return $query
            ->orderBy('starts_at')
            ->orderBy('owner_email')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (CalendarEventModel $model): CalendarEvent => $this->mapper->toDomain($model))
            ->all();
    }

    private function normalizeOrganizationCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}
