<?php

namespace App\Application\Contracts;

use App\Application\DTOs\OrganizationSnapshot;

interface OrganizationDataProviderInterface
{
    public function findByOwnerEmail(string $ownerEmail): ?OrganizationSnapshot;
}
