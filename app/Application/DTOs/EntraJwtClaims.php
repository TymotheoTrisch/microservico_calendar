<?php

namespace App\Application\DTOs;

final readonly class EntraJwtClaims
{
    /**
     * @param  array<int, string>  $roles
     * @param  array<int, string>  $scopes
     * @param  array<string, mixed>  $rawClaims
     */
    public function __construct(
        public string $tenantId,
        public ?string $appId,
        public ?string $authorizedParty,
        public array $roles,
        public array $scopes,
        public array $rawClaims,
    ) {
    }

    public function callerAppId(): ?string
    {
        return $this->appId !== null && $this->appId !== ''
            ? $this->appId
            : $this->authorizedParty;
    }
}
