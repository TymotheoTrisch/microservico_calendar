<?php

namespace App\Application\DTOs;

use App\Support\Enums\OrganizationResolutionSource;
use App\Support\Enums\OrganizationResolutionStatus;
use DateTimeImmutable;

final readonly class OrganizationSnapshot
{
    /**
     * @param  array<string, mixed>  $externalIdentifiers
     */
    public function __construct(
        public ?string $teamCode,
        public ?string $teamName,
        public ?string $sectorCode,
        public ?string $sectorName,
        public ?string $leaderEmail,
        public array $externalIdentifiers,
        public OrganizationResolutionStatus $resolutionStatus,
        public OrganizationResolutionSource $resolutionSource,
        public ?DateTimeImmutable $resolvedAt,
    ) {
    }

    public static function fromPayload(OrganizationContextInput $context): self
    {
        return new self(
            teamCode: self::normalizeCode($context->teamCode),
            teamName: $context->teamName,
            sectorCode: self::normalizeCode($context->sectorCode),
            sectorName: $context->sectorName,
            leaderEmail: $context->leaderEmail,
            externalIdentifiers: $context->externalIdentifiers ?? [],
            resolutionStatus: OrganizationResolutionStatus::RESOLVED,
            resolutionSource: OrganizationResolutionSource::PAYLOAD_OVERRIDE,
            resolvedAt: new DateTimeImmutable(),
        );
    }

    /**
     * @param  array<string, mixed>  $externalIdentifiers
     */
    public static function fromProvider(
        ?string $teamCode,
        ?string $teamName,
        ?string $sectorCode,
        ?string $sectorName,
        ?string $leaderEmail,
        array $externalIdentifiers,
        OrganizationResolutionSource $resolutionSource = OrganizationResolutionSource::DATABASE_PROVIDER,
    ): self {
        return new self(
            teamCode: self::normalizeCode($teamCode),
            teamName: $teamName,
            sectorCode: self::normalizeCode($sectorCode),
            sectorName: $sectorName,
            leaderEmail: $leaderEmail,
            externalIdentifiers: $externalIdentifiers,
            resolutionStatus: OrganizationResolutionStatus::RESOLVED,
            resolutionSource: $resolutionSource,
            resolvedAt: new DateTimeImmutable(),
        );
    }

    public static function pending(): self
    {
        return new self(
            teamCode: null,
            teamName: null,
            sectorCode: null,
            sectorName: null,
            leaderEmail: null,
            externalIdentifiers: [],
            resolutionStatus: OrganizationResolutionStatus::PENDING,
            resolutionSource: OrganizationResolutionSource::UNRESOLVED,
            resolvedAt: null,
        );
    }

    public function isResolved(): bool
    {
        return $this->resolutionStatus === OrganizationResolutionStatus::RESOLVED;
    }

    private static function normalizeCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}
