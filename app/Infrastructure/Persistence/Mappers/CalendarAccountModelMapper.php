<?php

namespace App\Infrastructure\Persistence\Mappers;

use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Support\Enums\OrganizationResolutionSource;
use App\Support\Enums\OrganizationResolutionStatus;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use DateTimeImmutable;

class CalendarAccountModelMapper
{
    public function toDomain(CalendarAccountModel $model): CalendarAccount
    {
        return new CalendarAccount(
            id: (string) $model->getAttribute('id'),
            sourceSystem: (string) $model->getAttribute('source_system'),
            ownerEmail: (string) $model->getAttribute('owner_email'),
            provider: (string) $model->getAttribute('provider'),
            providerAccountId: $model->getAttribute('provider_account_id'),
            providerCalendarId: $model->getAttribute('provider_calendar_id'),
            teamCode: $model->getAttribute('team_code'),
            teamName: $model->getAttribute('team_name'),
            sectorCode: $model->getAttribute('sector_code'),
            sectorName: $model->getAttribute('sector_name'),
            leaderEmail: $model->getAttribute('leader_email'),
            externalIdentifiers: $model->getAttribute('external_identifiers') ?? [],
            organizationResolutionStatus: OrganizationResolutionStatus::from(
                (string) $model->getAttribute('organization_resolution_status')
            ),
            organizationResolutionSource: OrganizationResolutionSource::from(
                (string) $model->getAttribute('organization_resolution_source')
            ),
            organizationResolvedAt: $model->getAttribute('organization_resolved_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('organization_resolved_at'))
                : null,
            syncEnabled: (bool) $model->getAttribute('sync_enabled'),
            lastSyncedAt: $model->getAttribute('last_synced_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('last_synced_at'))
                : null,
            createdAt: DateTimeImmutable::createFromInterface($model->getAttribute('created_at')),
            updatedAt: DateTimeImmutable::createFromInterface($model->getAttribute('updated_at')),
            deletedAt: $model->getAttribute('deleted_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('deleted_at'))
                : null,
        );
    }
}
