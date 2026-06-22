<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\DTOs\EntraOrganizationGroupSyncResult;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Support\Enums\OrganizationResolutionStatus;
use Throwable;

class EntraOrganizationGroupSyncService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly EntraOrganizationResolverService $entraOrganizationResolverService,
        private readonly AuditTrailService $auditTrailService,
    ) {
    }

    public function sync(): EntraOrganizationGroupSyncResult
    {
        $startedAt = microtime(true);
        $accounts = $this->calendarAccountRepository->findSyncEnabled();
        $accountsUpdated = 0;
        $groupsRead = 0;
        $conflicts = 0;
        $unresolved = 0;
        $conflictOwnerEmails = [];
        $unresolvedOwnerEmails = [];
        $failures = [];

        foreach ($accounts as $account) {
            try {
                $snapshot = $this->entraOrganizationResolverService->resolveForCalendarAccount($account);
                $groupsRead += (int) ($snapshot->externalIdentifiers['entra_group_last_sync']['groups_found'] ?? 0);

                $updated = $this->entraOrganizationResolverService->applySnapshot(
                    account: $account,
                    snapshot: $snapshot,
                    sourceSystem: CalendarAccount::GENERAL_SOURCE_SYSTEM,
                    operationType: 'graph_entra_group_organization_sync',
                );

                if ($updated !== $account) {
                    $accountsUpdated++;
                }

                if (isset($snapshot->externalIdentifiers['entra_group_conflict'])) {
                    $conflicts++;
                    $conflictOwnerEmails[] = $account->ownerEmail;
                } elseif ($snapshot->resolutionStatus === OrganizationResolutionStatus::PENDING) {
                    $unresolved++;
                    $unresolvedOwnerEmails[] = $account->ownerEmail;
                }
            } catch (Throwable $exception) {
                $failures[] = $account->ownerEmail.': '.$exception->getMessage();
            }
        }

        $result = new EntraOrganizationGroupSyncResult(
            groupsRead: $groupsRead,
            membersFound: $groupsRead,
            accountsScanned: count($accounts),
            accountsUpdated: $accountsUpdated,
            conflicts: $conflicts,
            unresolved: $unresolved,
            conflictOwnerEmails: $conflictOwnerEmails,
            unresolvedOwnerEmails: $unresolvedOwnerEmails,
            failures: $failures,
        );

        $this->auditTrailService->record(
            sourceSystem: CalendarAccount::GENERAL_SOURCE_SYSTEM,
            operationType: 'graph_entra_group_organization_sync',
            entityType: 'calendar_account',
            entityId: null,
            status: $failures === [] ? 'completed' : 'partial',
            provider: 'microsoft_graph',
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            errorCode: $failures === [] ? null : 'GRAPH_ENTRA_GROUP_SYNC_PARTIAL',
            errorMessage: $failures === [] ? null : implode(' | ', $failures),
            metadata: [
                'strategy' => 'user_transitive_member_of',
                'groups_read' => $result->groupsRead,
                'accounts_scanned' => $result->accountsScanned,
                'accounts_updated' => $result->accountsUpdated,
                'conflicts' => $result->conflicts,
                'unresolved' => $result->unresolved,
            ],
        );

        return $result;
    }
}
