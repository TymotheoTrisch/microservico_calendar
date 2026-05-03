<?php

namespace App\Integrations\MicrosoftGraph\Auth;

use App\Integrations\MicrosoftGraph\Exceptions\GraphAuthenticationException;
use Microsoft\Kiota\Authentication\Oauth\ClientCredentialContext;

class MicrosoftGraphClientCredentialsProvider
{
    public function __construct(
        private readonly string $tenantId,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $scope,
    ) {
        $this->assertRequiredValues();
    }

    public function tokenRequestContext(): ClientCredentialContext
    {
        return new ClientCredentialContext(
            tenantId: $this->tenantId,
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
        );
    }

    public function tenantId(): string
    {
        return $this->tenantId;
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function clientSecret(): string
    {
        return $this->clientSecret;
    }

    public function scope(): string
    {
        return $this->scope;
    }

    private function assertRequiredValues(): void
    {
        if (trim($this->tenantId) === '') {
            throw new GraphAuthenticationException('Microsoft Graph tenant_id is required.');
        }

        if (trim($this->clientId) === '') {
            throw new GraphAuthenticationException('Microsoft Graph client_id is required.');
        }

        if (trim($this->clientSecret) === '') {
            throw new GraphAuthenticationException('Microsoft Graph client_secret is required.');
        }

        if (trim($this->scope) === '') {
            throw new GraphAuthenticationException('Microsoft Graph scope is required.');
        }
    }
}
