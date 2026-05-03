<?php

namespace App\Infrastructure\Security;

use App\Application\Contracts\InternalConsumerResolverInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\ConsumerResourcePolicy;
use App\Support\Exceptions\InternalSecurityConfigurationException;
use Carbon\CarbonImmutable;

class ConfigInternalConsumerResolver implements InternalConsumerResolverInterface
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $consumers = [];

    /**
     * @var array<int, string>
     */
    private array $configurationErrors = [];

    public function __construct(
        array $consumers,
        private readonly bool $rejectPlaceholderCredentials = false,
    )
    {
        foreach ($consumers as $consumerKey => $consumer) {
            $this->consumers[$consumerKey] = $this->normalizeConsumer($consumerKey, $consumer);
        }
    }

    public function resolve(string $token): ?AuthenticatedConsumer
    {
        if ($this->configurationErrors !== []) {
            throw new InternalSecurityConfigurationException(
                'Internal authentication consumers are misconfigured.',
            );
        }

        foreach ($this->consumers as $sourceSystem => $consumer) {
            if (($consumer['enabled'] ?? true) !== true) {
                continue;
            }

            foreach ((array) $consumer['access_tokens'] as $accessToken) {
                if (! is_array($accessToken) || ! $this->credentialIsActive($accessToken)) {
                    continue;
                }

                if (! hash_equals((string) $accessToken['value'], $token)) {
                    continue;
                }

                $activeSigningSecrets = array_values(array_map(
                    static fn (array $credential): string => (string) $credential['value'],
                    array_filter(
                        (array) $consumer['signing_secrets'],
                        fn (mixed $credential): bool => is_array($credential) && $this->credentialIsActive($credential),
                    ),
                ));

                if ($activeSigningSecrets === []) {
                    throw new InternalSecurityConfigurationException(
                        'Internal request signing secrets are missing or invalid.',
                    );
                }

                return new AuthenticatedConsumer(
                    consumerId: (string) $consumer['consumer_id'],
                    sourceSystem: (string) $consumer['source_system'],
                    scopes: (array) $consumer['scopes'],
                    signingSecrets: $activeSigningSecrets,
                    allowedIps: (array) $consumer['allowed_ips'],
                    allowedCidrs: (array) $consumer['allowed_cidrs'],
                    capabilities: (array) $consumer['capabilities'],
                    resourcePolicy: $consumer['resource_policy'],
                );
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $consumer
     * @return array<string, mixed>
     */
    private function normalizeConsumer(string $consumerKey, array $consumer): array
    {
        $consumerId = trim((string) ($consumer['consumer_id'] ?? $consumerKey));
        $sourceSystem = trim((string) ($consumer['source_system'] ?? $consumerId));
        $scopes = array_values(array_filter(
            (array) ($consumer['scopes'] ?? ['*']),
            static fn (mixed $scope): bool => is_string($scope) && trim($scope) !== '',
        ));
        $accessTokens = $this->normalizeCredentialList(
            (array) ($consumer['access_tokens'] ?? []),
            $consumerKey,
            'access_token',
        );
        $signingSecrets = $this->normalizeCredentialList(
            (array) ($consumer['signing_secrets'] ?? []),
            $consumerKey,
            'signing_secret',
        );
        $allowedIps = $this->normalizeStringList((array) ($consumer['allowed_ips'] ?? []));
        $allowedCidrs = $this->normalizeStringList((array) ($consumer['allowed_cidrs'] ?? []));
        $capabilities = $this->normalizeCapabilities(
            (array) ($consumer['capabilities'] ?? []),
            $sourceSystem,
        );
        $resourcePolicy = $this->normalizeResourcePolicy($consumer);

        if ($consumerId === '') {
            $this->configurationErrors[] = sprintf('Consumer "%s" is missing consumer_id.', $consumerKey);
        }

        if ($sourceSystem === '') {
            $this->configurationErrors[] = sprintf('Consumer "%s" is missing source_system.', $consumerKey);
        }

        if ($accessTokens === []) {
            $this->configurationErrors[] = sprintf('Consumer "%s" is missing active access tokens.', $consumerKey);
        }

        if ($signingSecrets === []) {
            $this->configurationErrors[] = sprintf('Consumer "%s" is missing signing secrets.', $consumerKey);
        }

        return [
            'consumer_id' => $consumerId,
            'source_system' => $sourceSystem,
            'enabled' => ($consumer['enabled'] ?? true) === true,
            'scopes' => $scopes !== [] ? $scopes : ['*'],
            'access_tokens' => $accessTokens,
            'signing_secrets' => $signingSecrets,
            'allowed_ips' => $allowedIps,
            'allowed_cidrs' => $allowedCidrs,
            'capabilities' => $capabilities,
            'resource_policy' => $resourcePolicy,
        ];
    }

    /**
     * @param  array<int, mixed>  $credentials
     * @return array<int, array<string, mixed>>
     */
    private function normalizeCredentialList(array $credentials, string $consumerKey, string $credentialType): array
    {
        $normalized = [];

        foreach ($credentials as $index => $credential) {
            if (! is_array($credential)) {
                continue;
            }

            $value = trim((string) ($credential['value'] ?? ''));

            if ($value === '') {
                continue;
            }

            if ($this->rejectPlaceholderCredentials && $this->credentialLooksLikePlaceholder($value)) {
                $this->configurationErrors[] = sprintf(
                    'Consumer "%s" uses a placeholder %s value for credential "%s".',
                    $consumerKey,
                    $credentialType,
                    trim((string) ($credential['id'] ?? 'credential-'.$index)),
                );

                continue;
            }

            $normalized[] = [
                'id' => trim((string) ($credential['id'] ?? 'credential-'.$index)),
                'value' => $value,
                'enabled' => ($credential['enabled'] ?? true) === true,
                'expires_at' => is_string($credential['expires_at'] ?? null)
                    ? trim((string) $credential['expires_at'])
                    : null,
                'revoked_at' => is_string($credential['revoked_at'] ?? null)
                    ? trim((string) $credential['revoked_at'])
                    : null,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function normalizeStringList(array $values): array
    {
        return array_values(array_filter(
            array_map(
                static fn (mixed $value): string => is_string($value) ? trim($value) : '',
                $values,
            ),
            static fn (string $value): bool => $value !== '',
        ));
    }

    /**
     * @param  array<string, mixed>  $credential
     */
    private function credentialIsActive(array $credential): bool
    {
        if (($credential['enabled'] ?? true) !== true) {
            return false;
        }

        $revokedAt = $this->parseDateTime($credential['revoked_at'] ?? null);

        if ($revokedAt !== null && $revokedAt->isPast()) {
            return false;
        }

        $expiresAt = $this->parseDateTime($credential['expires_at'] ?? null);

        if ($expiresAt !== null && $expiresAt->isPast()) {
            return false;
        }

        return true;
    }

    private function parseDateTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            $this->configurationErrors[] = sprintf('Invalid credential date "%s".', $value);

            return null;
        }
    }

    private function credentialLooksLikePlaceholder(string $value): bool
    {
        $value = trim($value);
        $normalized = strtolower($value);

        if ($value === '') {
            return true;
        }

        if (preg_match('/^(__.+__|<.+>)$/', $value) === 1) {
            return true;
        }

        foreach (['change-me-', 'replace-me-', 'example-', 'placeholder-', 'todo-', 'test-'] as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $capabilities
     * @return array<string, bool>
     */
    private function normalizeCapabilities(array $capabilities, string $sourceSystem): array
    {
        $normalized = [];

        foreach ($capabilities as $capability => $enabled) {
            if (! is_string($capability) || trim($capability) === '') {
                continue;
            }

            $normalized[trim($capability)] = $enabled === true;
        }

        if (! array_key_exists('organization_override', $normalized)) {
            $normalized['organization_override'] = in_array($sourceSystem, ['home_office', 'calendar_global'], true);
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $consumer
     */
    private function normalizeResourcePolicy(array $consumer): ConsumerResourcePolicy
    {
        return new ConsumerResourcePolicy(
            allowAllAccounts: ($consumer['allow_all_accounts'] ?? true) === true,
            allowedOwnerEmails: $this->normalizeEmailList((array) ($consumer['allowed_owner_emails'] ?? [])),
            allowedTeamCodes: $this->normalizeLowercaseList((array) ($consumer['allowed_team_codes'] ?? [])),
            allowedSectorCodes: $this->normalizeLowercaseList((array) ($consumer['allowed_sector_codes'] ?? [])),
            allowedEventSources: $this->normalizeStringList((array) ($consumer['allowed_event_sources'] ?? [])),
            allowedOperations: $this->normalizeStringList((array) ($consumer['allowed_operations'] ?? [])),
        );
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function normalizeEmailList(array $values): array
    {
        return array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $value): string => is_string($value) ? mb_strtolower(trim($value)) : '',
                $values,
            ),
            static fn (string $value): bool => $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
        )));
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function normalizeLowercaseList(array $values): array
    {
        return array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $value): string => is_string($value) ? mb_strtolower(trim($value)) : '',
                $values,
            ),
            static fn (string $value): bool => $value !== '',
        )));
    }
}
