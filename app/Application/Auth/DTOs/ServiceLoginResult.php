<?php

namespace App\Application\Auth\DTOs;

use Carbon\CarbonImmutable;

final readonly class ServiceLoginResult
{
    /**
     * @param  array<int, string>  $permissions
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $operations
     * @param  array<string, mixed>|null  $application
     * @param  array<string, mixed>|null  $user
     */
    public function __construct(
        public string $token,
        public CarbonImmutable $expiresAt,
        public ?CarbonImmutable $refreshExpiresAt,
        public string $authMode,
        public string $consumerId,
        public string $displayName,
        public string $sourceSystem,
        public array $permissions,
        public array $scopes,
        public array $operations,
        public string $sessionId,
        public ?array $application = null,
        public ?array $user = null,
        public ?string $sessionChainId = null,
        public ?CarbonImmutable $absoluteExpiresAt = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toResponseData(): array
    {
        $data = [
            'token' => $this->token,
            'token_type' => 'Bearer',
            'expires_at' => $this->expiresAt->utc()->toIso8601String(),
            'refresh_expires_at' => $this->refreshExpiresAt?->utc()->toIso8601String(),
            'auth_mode' => $this->authMode,
            'session' => [
                'id' => $this->sessionId,
                'session_chain_id' => $this->sessionChainId,
                'expires_at' => $this->expiresAt->utc()->toIso8601String(),
                'refresh_expires_at' => $this->refreshExpiresAt?->utc()->toIso8601String(),
                'absolute_expires_at' => $this->absoluteExpiresAt?->utc()->toIso8601String(),
            ],
            'consumer' => [
                'consumer_id' => $this->consumerId,
                'display_name' => $this->displayName,
                'source_system' => $this->sourceSystem,
            ],
            'permissions' => $this->permissions,
            'scopes' => $this->scopes,
            'operations' => $this->operations,
        ];

        if ($this->application !== null) {
            $data['application'] = $this->application;
        }

        if ($this->user !== null) {
            $data['user'] = $this->user;
        }

        return $data;
    }
}
