<?php

namespace App\Application\Services;

use App\Application\Contracts\OrganizationDataProviderInterface;
use App\Application\DTOs\OrganizationContextInput;
use App\Application\DTOs\OrganizationSnapshot;

class OrganizationResolverService
{
    public function __construct(
        private readonly OrganizationDataProviderInterface $organizationDataProvider,
    ) {
    }

    public function resolve(string $ownerEmail, ?OrganizationContextInput $trustedContext = null): OrganizationSnapshot
    {
        if ($trustedContext !== null) {
            return OrganizationSnapshot::fromPayload($trustedContext);
        }

        $providerSnapshot = $this->organizationDataProvider->findByOwnerEmail($ownerEmail);

        if ($providerSnapshot !== null) {
            return $providerSnapshot;
        }

        return OrganizationSnapshot::pending();
    }
}
