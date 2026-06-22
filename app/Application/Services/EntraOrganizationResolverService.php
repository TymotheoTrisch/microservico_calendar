<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventReadModelRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EntraUserGroupProviderInterface;
use App\Application\DTOs\OrganizationSnapshot;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Support\Enums\OrganizationResolutionStatus;
use DateTimeImmutable;
use Throwable;
use Illuminate\Support\Facades\Cache;

class EntraOrganizationResolverService
{
    public function __construct(
        private readonly EntraUserGroupProviderInterface $userGroupProvider,
        private readonly EntraOrganizationGroupClassifier $classifier,
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly CalendarEventReadModelRepositoryInterface $readModelRepository,
        private readonly AuditTrailService $auditTrailService,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) config('services.entra_organization.auto_resolution_enabled', true);
    }

    public function resolveForCalendarAccount(CalendarAccount $account): OrganizationSnapshot
    {
        return $this->resolveForOwnerEmail($account->ownerEmail, $account->providerAccountId);
    }

    public function resolveForOwnerEmail(string $ownerEmail, ?string $providerAccountId = null): OrganizationSnapshot
    {
        $userId = $providerAccountId !== null && trim($providerAccountId) !== ''
            ? $providerAccountId
            : $ownerEmail;

        $cacheSeconds = max(0, (int) config('services.entra_organization.resolution_cache_seconds', 3600));
        $groups = $cacheSeconds > 0
            ? Cache::remember(
                key: $this->cacheKey($userId),
                ttl: $cacheSeconds,
                callback: fn (): array => $this->userGroupProvider->groupsForUser($userId),
            )
            : $this->userGroupProvider->groupsForUser($userId);

        return $this->classifier->classify($groups);
    }

    public function refreshCalendarAccount(
        CalendarAccount $account,
        string $sourceSystem,
        string $operationType = 'calendar_account_organization_refresh',
    ): CalendarAccount {
        if (! $this->enabled()) {
            return $account;
        }

        $startedAt = hrtime(true);

        try {
            return $this->applySnapshot(
                account: $account,
                snapshot: $this->resolveForCalendarAccount($account),
                sourceSystem: $sourceSystem,
                operationType: $operationType,
                durationMs: $this->elapsedMs($startedAt),
            );
        } catch (Throwable $exception) {
            $this->auditTrailService->record(
                sourceSystem: $sourceSystem,
                operationType: $operationType,
                entityType: 'calendar_account',
                entityId: $account->id,
                status: 'failed',
                provider: 'microsoft_graph',
                durationMs: $this->elapsedMs($startedAt),
                errorCode: 'GRAPH_ENTRA_USER_GROUP_RESOLUTION_FAILED',
                errorMessage: $exception->getMessage(),
                metadata: [
                    'owner_email' => $account->ownerEmail,
                    'snapshot_preserved' => true,
                ],
            );

            return $account;
        }
    }

    public function applySnapshot(
        CalendarAccount $account,
        OrganizationSnapshot $snapshot,
        string $sourceSystem,
        string $operationType = 'calendar_account_organization_refresh',
        ?int $durationMs = null,
    ): CalendarAccount {
        if (! $this->snapshotDiffers($account, $snapshot)) {
            return $account;
        }

        $updatedAccount = $this->calendarAccountRepository->update(new CalendarAccount(
            id: $account->id,
            sourceSystem: $account->sourceSystem,
            ownerEmail: $account->ownerEmail,
            provider: $account->provider,
            providerAccountId: $account->providerAccountId,
            providerCalendarId: $account->providerCalendarId,
            teamCode: $snapshot->teamCode,
            teamName: $snapshot->teamName,
            sectorCode: $snapshot->sectorCode,
            sectorName: $snapshot->sectorName,
            leaderEmail: $snapshot->leaderEmail,
            externalIdentifiers: $snapshot->externalIdentifiers,
            organizationResolutionStatus: $snapshot->resolutionStatus,
            organizationResolutionSource: $snapshot->resolutionSource,
            organizationResolvedAt: $snapshot->resolvedAt,
            syncEnabled: $account->syncEnabled,
            lastSyncedAt: $account->lastSyncedAt,
            createdAt: $account->createdAt,
            updatedAt: new DateTimeImmutable(),
            deletedAt: $account->deletedAt,
        ));

        $this->calendarEventRepository->refreshOrganizationSnapshotForCalendarAccount($updatedAccount);
        $this->readModelRepository->refreshOrganizationSnapshotForCalendarAccount($updatedAccount);
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: 'calendar_account',
            entityId: $updatedAccount->id,
            status: $snapshot->resolutionStatus === OrganizationResolutionStatus::RESOLVED ? 'completed' : 'pending',
            provider: 'microsoft_graph',
            durationMs: $durationMs,
            metadata: [
                'owner_email' => $updatedAccount->ownerEmail,
                'team_code' => $snapshot->teamCode,
                'sector_code' => $snapshot->sectorCode,
                'organization_resolution_status' => $snapshot->resolutionStatus->value,
                'organization_resolution_source' => $snapshot->resolutionSource->value,
                'groups_found' => $snapshot->externalIdentifiers['entra_group_last_sync']['groups_found'] ?? null,
            ],
        );

        return $updatedAccount;
    }

    private function elapsedMs(int $startedAt): int
    {
        return max(0, (int) ((hrtime(true) - $startedAt) / 1_000_000));
    }

    private function snapshotDiffers(CalendarAccount $account, OrganizationSnapshot $snapshot): bool
    {
        return $account->teamCode !== $snapshot->teamCode
            || $account->teamName !== $snapshot->teamName
            || $account->sectorCode !== $snapshot->sectorCode
            || $account->sectorName !== $snapshot->sectorName
            || $account->leaderEmail !== $snapshot->leaderEmail
            || $account->externalIdentifiers !== $snapshot->externalIdentifiers
            || $account->organizationResolutionStatus !== $snapshot->resolutionStatus
            || $account->organizationResolutionSource !== $snapshot->resolutionSource
            || $this->normalizeDate($account->organizationResolvedAt) !== $this->normalizeDate($snapshot->resolvedAt);
    }

    private function normalizeDate(?DateTimeImmutable $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }

    private function cacheKey(string $userId): string
    {
        return 'entra-organization-groups:'.sha1(mb_strtolower(trim($userId)));
    }
}
