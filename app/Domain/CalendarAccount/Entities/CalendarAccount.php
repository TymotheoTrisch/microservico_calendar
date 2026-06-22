<?php

namespace App\Domain\CalendarAccount\Entities;

use App\Support\Enums\OrganizationResolutionSource;
use App\Support\Enums\OrganizationResolutionStatus;
use DateTimeImmutable;

final readonly class CalendarAccount
{
    public const GENERAL_SOURCE_SYSTEM = 'calendar_platform';

    /**
     * @param  array<string, mixed>  $externalIdentifiers
     */
    public function __construct(
        public string $id,
        public string $sourceSystem,
        public string $ownerEmail,
        public string $provider,
        public ?string $providerAccountId,
        public ?string $providerCalendarId,
        public ?string $teamCode,
        public ?string $teamName,
        public ?string $sectorCode,
        public ?string $sectorName,
        public ?string $leaderEmail,
        public array $externalIdentifiers,
        public OrganizationResolutionStatus $organizationResolutionStatus,
        public OrganizationResolutionSource $organizationResolutionSource,
        public ?DateTimeImmutable $organizationResolvedAt,
        public bool $syncEnabled,
        public ?DateTimeImmutable $lastSyncedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $deletedAt,
    ) {
    }
}
