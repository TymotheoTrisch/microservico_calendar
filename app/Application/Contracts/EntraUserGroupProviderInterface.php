<?php

namespace App\Application\Contracts;

use App\Application\DTOs\EntraUserGroup;

interface EntraUserGroupProviderInterface
{
    /**
     * @return array<int, EntraUserGroup>
     */
    public function groupsForUser(string $userId): array;
}
