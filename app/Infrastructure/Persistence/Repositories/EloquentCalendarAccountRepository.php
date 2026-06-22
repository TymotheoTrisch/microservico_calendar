<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Infrastructure\Persistence\Mappers\CalendarAccountModelMapper;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;

class EloquentCalendarAccountRepository implements CalendarAccountRepositoryInterface
{
    public function __construct(
        private readonly CalendarAccountModelMapper $mapper,
    ) {
    }

    public function findById(string $calendarAccountId): ?CalendarAccount
    {
        $model = CalendarAccountModel::query()->find($calendarAccountId);

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByOwnerEmail(string $ownerEmail): ?CalendarAccount
    {
        $model = CalendarAccountModel::query()
            ->whereRaw('LOWER(owner_email) = ?', [mb_strtolower($ownerEmail)])
            ->orderBy('created_at')
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByIdIncludingArchived(string $calendarAccountId): ?CalendarAccount
    {
        $model = CalendarAccountModel::withTrashed()->find($calendarAccountId);

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findByOwnerEmailIncludingArchived(string $ownerEmail): ?CalendarAccount
    {
        $model = CalendarAccountModel::withTrashed()
            ->whereRaw('LOWER(owner_email) = ?', [mb_strtolower($ownerEmail)])
            ->orderBy('created_at')
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function existsByTeamCode(string $teamCode): bool
    {
        return CalendarAccountModel::query()
            ->where('team_code', $this->normalizeOrganizationCode($teamCode))
            ->exists();
    }

    public function existsBySectorCode(string $sectorCode): bool
    {
        return CalendarAccountModel::query()
            ->where('sector_code', $this->normalizeOrganizationCode($sectorCode))
            ->exists();
    }

    public function create(CalendarAccount $calendarAccount): CalendarAccount
    {
        $model = new CalendarAccountModel();
        $model->forceFill($this->toPersistenceAttributes($calendarAccount));
        $model->save();

        $model->refresh();

        return $this->mapper->toDomain($model);
    }

    public function update(CalendarAccount $calendarAccount): CalendarAccount
    {
        $model = CalendarAccountModel::query()->findOrFail($calendarAccount->id);
        $model->forceFill($this->toPersistenceAttributes($calendarAccount));
        $model->save();

        $model->refresh();

        return $this->mapper->toDomain($model);
    }

    public function archive(string $calendarAccountId): CalendarAccount
    {
        $model = CalendarAccountModel::withTrashed()->findOrFail($calendarAccountId);

        if ($model->sync_enabled !== false) {
            $model->sync_enabled = false;
        }

        $model->updated_at = now();
        $model->save();

        if ($model->trashed() === false) {
            $model->delete();
        }

        $model->refresh();

        return $this->mapper->toDomain($model);
    }

    public function findSyncEnabled(): array
    {
        return CalendarAccountModel::query()
            ->where('sync_enabled', true)
            ->orderBy('owner_email')
            ->get()
            ->map(fn (CalendarAccountModel $model): CalendarAccount => $this->mapper->toDomain($model))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function toPersistenceAttributes(CalendarAccount $calendarAccount): array
    {
        return [
            'id' => $calendarAccount->id,
            'source_system' => $calendarAccount->sourceSystem,
            'owner_email' => $calendarAccount->ownerEmail,
            'provider' => $calendarAccount->provider,
            'provider_account_id' => $calendarAccount->providerAccountId,
            'provider_calendar_id' => $calendarAccount->providerCalendarId,
            'team_code' => $this->normalizeOrganizationCode($calendarAccount->teamCode),
            'team_name' => $calendarAccount->teamName,
            'sector_code' => $this->normalizeOrganizationCode($calendarAccount->sectorCode),
            'sector_name' => $calendarAccount->sectorName,
            'leader_email' => $calendarAccount->leaderEmail,
            'external_identifiers' => $calendarAccount->externalIdentifiers,
            'organization_resolution_status' => $calendarAccount->organizationResolutionStatus->value,
            'organization_resolution_source' => $calendarAccount->organizationResolutionSource->value,
            'organization_resolved_at' => $calendarAccount->organizationResolvedAt,
            'sync_enabled' => $calendarAccount->syncEnabled,
            'last_synced_at' => $calendarAccount->lastSyncedAt,
            'created_at' => $calendarAccount->createdAt,
            'updated_at' => $calendarAccount->updatedAt,
            'deleted_at' => $calendarAccount->deletedAt,
        ];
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
