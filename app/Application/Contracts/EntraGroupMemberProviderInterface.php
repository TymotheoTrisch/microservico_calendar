<?php

namespace App\Application\Contracts;

use App\Application\DTOs\EntraGroupMember;

interface EntraGroupMemberProviderInterface
{
    /**
     * @return array<int, EntraGroupMember>
     */
    public function members(string $groupId): array;
}
