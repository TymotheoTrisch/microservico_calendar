<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventReadModelRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\OrganizationContextInput;
use App\Application\DTOs\OrganizationSnapshot;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Support\Enums\OrganizationResolutionSource;
use App\Support\Enums\OrganizationResolutionStatus;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CalendarAccountProvisioningService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly CalendarEventReadModelRepositoryInterface $calendarEventReadModelRepository,
        private readonly OrganizationResolverService $organizationResolverService,
        private readonly EntraOrganizationResolverService $entraOrganizationResolverService,
        private readonly AuditTrailService $auditTrailService,
        private readonly CalendarAccessProfileResolverService $calendarAccessProfileResolverService,
    ) {
    }

    public function createByOwnerEmail(
        string $ownerEmail,
        string $sourceSystem,
        string $calendarAccessProfileCode,
        bool $syncEnabled,
        bool $panelAccessEnabled,
        ?string $panelAccessNotes = null,
        ?OrganizationContextInput $organizationContext = null,
    ): CalendarAccount {
        $ownerEmail = mb_strtolower(trim($ownerEmail));
        $existing = $this->calendarAccountRepository->findByOwnerEmail($ownerEmail);

        if ($existing !== null) {
            throw new InvalidArgumentException('calendar_account_already_exists');
        }

        return Cache::lock(
            sprintf('calendar-account-register:%s', $ownerEmail),
            (int) config('services.sync.redis_lock_seconds', 30),
        )->block(5, function () use ($ownerEmail, $sourceSystem, $calendarAccessProfileCode, $syncEnabled, $panelAccessEnabled, $panelAccessNotes, $organizationContext): CalendarAccount {
            $existing = $this->calendarAccountRepository->findByOwnerEmail($ownerEmail);

            if ($existing !== null) {
                throw new InvalidArgumentException('calendar_account_already_exists');
            }

            $profile = $this->calendarAccessProfileResolverService->resolveProfileByCode($calendarAccessProfileCode);
            $snapshot = $this->resolveOrganizationSnapshot($ownerEmail, $sourceSystem, $organizationContext);
            $now = new DateTimeImmutable();
            $account = $this->calendarAccountRepository->create(new CalendarAccount(
                id: (string) Str::uuid(),
                sourceSystem: CalendarAccount::GENERAL_SOURCE_SYSTEM,
                ownerEmail: $ownerEmail,
                provider: 'microsoft_graph',
                providerAccountId: null,
                providerCalendarId: null,
                teamCode: $snapshot->teamCode,
                teamName: $snapshot->teamName,
                sectorCode: $snapshot->sectorCode,
                sectorName: $snapshot->sectorName,
                leaderEmail: $snapshot->leaderEmail,
                externalIdentifiers: $snapshot->externalIdentifiers,
                organizationResolutionStatus: $snapshot->resolutionStatus,
                organizationResolutionSource: $snapshot->resolutionSource,
                organizationResolvedAt: $snapshot->resolvedAt,
                syncEnabled: $syncEnabled,
                lastSyncedAt: null,
                createdAt: $now,
                updatedAt: $now,
                deletedAt: null,
            ));

            \App\Infrastructure\Persistence\Models\CalendarAccountModel::query()
                ->where('id', $account->id)
                ->update([
                    'panel_access_enabled' => $panelAccessEnabled,
                    'panel_access_status' => $panelAccessEnabled ? 'active' : 'disabled',
                    'calendar_access_profile_id' => (string) $profile->getAttribute('id'),
                    'panel_access_notes' => $panelAccessNotes,
                    'updated_at' => $now,
                ]);

            $this->recordResolutionAudit($account, $sourceSystem, $snapshot, true);

            return $account;
        });
    }

    public function refreshOrganizationSnapshot(
        CalendarAccount $calendarAccount,
        string $sourceSystem,
        ?OrganizationContextInput $organizationContext = null,
    ): CalendarAccount {
        $resolvedSnapshot = $this->resolveOrganizationSnapshot(
            ownerEmail: $calendarAccount->ownerEmail,
            sourceSystem: $sourceSystem,
            organizationContext: $organizationContext,
            providerAccountId: $calendarAccount->providerAccountId,
        );
        $mergedSnapshot = $this->mergeSnapshot($calendarAccount, $resolvedSnapshot);

        if (! $this->snapshotDiffers($calendarAccount, $mergedSnapshot)) {
            return $calendarAccount;
        }

        $updatedAccount = $this->calendarAccountRepository->update(new CalendarAccount(
            id: $calendarAccount->id,
            sourceSystem: $calendarAccount->sourceSystem,
            ownerEmail: $calendarAccount->ownerEmail,
            provider: $calendarAccount->provider,
            providerAccountId: $calendarAccount->providerAccountId,
            providerCalendarId: $calendarAccount->providerCalendarId,
            teamCode: $mergedSnapshot->teamCode,
            teamName: $mergedSnapshot->teamName,
            sectorCode: $mergedSnapshot->sectorCode,
            sectorName: $mergedSnapshot->sectorName,
            leaderEmail: $mergedSnapshot->leaderEmail,
            externalIdentifiers: $mergedSnapshot->externalIdentifiers,
            organizationResolutionStatus: $mergedSnapshot->resolutionStatus,
            organizationResolutionSource: $mergedSnapshot->resolutionSource,
            organizationResolvedAt: $mergedSnapshot->resolvedAt,
            syncEnabled: $calendarAccount->syncEnabled,
            lastSyncedAt: $calendarAccount->lastSyncedAt,
            createdAt: $calendarAccount->createdAt,
            updatedAt: new DateTimeImmutable(),
            deletedAt: $calendarAccount->deletedAt,
        ));

        $this->calendarEventRepository->refreshOrganizationSnapshotForCalendarAccount($updatedAccount);
        $this->calendarEventReadModelRepository->refreshOrganizationSnapshotForCalendarAccount($updatedAccount);
        $this->recordResolutionAudit($updatedAccount, $sourceSystem, $mergedSnapshot, false);

        return $updatedAccount;
    }

    private function mergeSnapshot(CalendarAccount $calendarAccount, OrganizationSnapshot $incomingSnapshot): OrganizationSnapshot
    {
        if (
            $calendarAccount->organizationResolutionSource === OrganizationResolutionSource::PAYLOAD_OVERRIDE
            && $incomingSnapshot->resolutionSource === OrganizationResolutionSource::DATABASE_PROVIDER
        ) {
            return new OrganizationSnapshot(
                teamCode: $calendarAccount->teamCode,
                teamName: $calendarAccount->teamName,
                sectorCode: $calendarAccount->sectorCode,
                sectorName: $calendarAccount->sectorName,
                leaderEmail: $calendarAccount->leaderEmail,
                externalIdentifiers: $calendarAccount->externalIdentifiers,
                resolutionStatus: $calendarAccount->organizationResolutionStatus,
                resolutionSource: $calendarAccount->organizationResolutionSource,
                resolvedAt: $calendarAccount->organizationResolvedAt,
            );
        }

        if ($incomingSnapshot->isResolved()) {
            return $incomingSnapshot;
        }

        if ($calendarAccount->organizationResolutionStatus === OrganizationResolutionStatus::RESOLVED) {
            return new OrganizationSnapshot(
                teamCode: $calendarAccount->teamCode,
                teamName: $calendarAccount->teamName,
                sectorCode: $calendarAccount->sectorCode,
                sectorName: $calendarAccount->sectorName,
                leaderEmail: $calendarAccount->leaderEmail,
                externalIdentifiers: $calendarAccount->externalIdentifiers,
                resolutionStatus: $calendarAccount->organizationResolutionStatus,
                resolutionSource: $calendarAccount->organizationResolutionSource,
                resolvedAt: $calendarAccount->organizationResolvedAt,
            );
        }

        return $incomingSnapshot;
    }

    private function snapshotDiffers(CalendarAccount $calendarAccount, OrganizationSnapshot $snapshot): bool
    {
        return $calendarAccount->teamCode !== $snapshot->teamCode
            || $calendarAccount->teamName !== $snapshot->teamName
            || $calendarAccount->sectorCode !== $snapshot->sectorCode
            || $calendarAccount->sectorName !== $snapshot->sectorName
            || $calendarAccount->leaderEmail !== $snapshot->leaderEmail
            || $calendarAccount->externalIdentifiers !== $snapshot->externalIdentifiers
            || $calendarAccount->organizationResolutionStatus !== $snapshot->resolutionStatus
            || $calendarAccount->organizationResolutionSource !== $snapshot->resolutionSource
            || $this->normalizeDate($calendarAccount->organizationResolvedAt) !== $this->normalizeDate($snapshot->resolvedAt);
    }

    private function normalizeDate(?DateTimeImmutable $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }

    private function recordResolutionAudit(
        CalendarAccount $calendarAccount,
        string $sourceSystem,
        OrganizationSnapshot $snapshot,
        bool $created,
    ): void {
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: $created ? 'calendar_account_bootstrap' : 'calendar_account_organization_refresh',
            entityType: 'calendar_account',
            entityId: $calendarAccount->id,
            status: $snapshot->resolutionStatus === OrganizationResolutionStatus::RESOLVED ? 'completed' : 'pending',
            provider: $snapshot->resolutionSource === OrganizationResolutionSource::ENTRA_GROUP
                ? 'microsoft_graph'
                : 'organization_directory',
            metadata: [
                'owner_email' => $calendarAccount->ownerEmail,
                'team_code' => $snapshot->teamCode,
                'sector_code' => $snapshot->sectorCode,
                'organization_resolution_status' => $snapshot->resolutionStatus->value,
                'organization_resolution_source' => $snapshot->resolutionSource->value,
            ],
        );
    }

    private function resolveOrganizationSnapshot(
        string $ownerEmail,
        string $sourceSystem,
        ?OrganizationContextInput $organizationContext,
        ?string $providerAccountId = null,
    ): OrganizationSnapshot {
        if ($organizationContext !== null) {
            return $this->organizationResolverService->resolve($ownerEmail, $organizationContext);
        }

        if ($this->entraOrganizationResolverService->enabled()) {
            try {
                return $this->entraOrganizationResolverService->resolveForOwnerEmail($ownerEmail, $providerAccountId);
            } catch (\Throwable $exception) {
                $this->auditTrailService->record(
                    sourceSystem: $sourceSystem,
                    operationType: 'calendar_account_bootstrap_organization_graph_resolution',
                    entityType: 'calendar_account',
                    entityId: null,
                    status: 'failed',
                    provider: 'microsoft_graph',
                    errorCode: 'GRAPH_ENTRA_USER_GROUP_RESOLUTION_FAILED',
                    errorMessage: $exception->getMessage(),
                    metadata: [
                        'owner_email' => $ownerEmail,
                        'fallback' => 'organization_resolver',
                    ],
                );
            }
        }

        return $this->organizationResolverService->resolve($ownerEmail);
    }
}
