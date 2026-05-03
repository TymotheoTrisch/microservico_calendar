<?php

namespace App\Application\DTOs;

final readonly class EntraOrganizationGroupSyncResult
{
    /**
     * @param  array<int, string>  $conflictOwnerEmails
     * @param  array<int, string>  $unresolvedOwnerEmails
     * @param  array<int, string>  $failures
     */
    public function __construct(
        public int $groupsRead,
        public int $membersFound,
        public int $accountsScanned,
        public int $accountsUpdated,
        public int $conflicts,
        public int $unresolved,
        public array $conflictOwnerEmails,
        public array $unresolvedOwnerEmails,
        public array $failures,
    ) {
    }
}
