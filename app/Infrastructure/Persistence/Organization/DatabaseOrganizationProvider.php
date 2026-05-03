<?php

namespace App\Infrastructure\Persistence\Organization;

use App\Application\Contracts\OrganizationDataProviderInterface;
use App\Application\DTOs\OrganizationSnapshot;
use App\Support\Enums\OrganizationResolutionSource;
use Illuminate\Support\Facades\DB;

class DatabaseOrganizationProvider implements OrganizationDataProviderInterface
{
    public function findByOwnerEmail(string $ownerEmail): ?OrganizationSnapshot
    {
        $record = DB::table('organization_directory_entries')
            ->whereRaw('LOWER(owner_email) = ?', [mb_strtolower($ownerEmail)])
            ->first();

        if ($record === null) {
            return null;
        }

        $source = is_string($record->provider_source) && trim($record->provider_source) !== ''
            ? OrganizationResolutionSource::from($record->provider_source)
            : OrganizationResolutionSource::DATABASE_PROVIDER;

        /** @var array<string, mixed> $externalIdentifiers */
        $externalIdentifiers = is_array($record->external_identifiers)
            ? $record->external_identifiers
            : (array) json_decode((string) ($record->external_identifiers ?? '[]'), true);

        return OrganizationSnapshot::fromProvider(
            teamCode: $record->team_code,
            teamName: $record->team_name,
            sectorCode: $record->sector_code,
            sectorName: $record->sector_name,
            leaderEmail: $record->leader_email,
            externalIdentifiers: $externalIdentifiers,
            resolutionSource: $source,
        );
    }
}
