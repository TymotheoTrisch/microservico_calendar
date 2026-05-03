<?php

namespace App\Application\Services;

use App\Application\DTOs\ConsumerConfigDefinition;

class ConsumerConfigNormalizer
{
    /**
     * @param  array<string, mixed>  $consumer
     */
    public function normalize(string $consumerKey, array $consumer): ?ConsumerConfigDefinition
    {
        $consumerId = trim((string) ($consumer['consumer_id'] ?? ''));
        $entraAppId = $this->normalizeCode($consumer['entra_app_id'] ?? null);
        $sourceSystem = trim((string) ($consumer['source_system'] ?? ''));

        if ($consumerId === '' || $entraAppId === '' || $sourceSystem === '') {
            return null;
        }

        return new ConsumerConfigDefinition(
            consumerId: $consumerId,
            displayName: trim((string) ($consumer['display_name'] ?? $consumerId)),
            entraAppId: $entraAppId,
            sourceSystem: $sourceSystem,
            enabled: ($consumer['enabled'] ?? true) === true,
            allowAllAccounts: ($consumer['allow_all_accounts'] ?? true) === true,
            description: is_string($consumer['description'] ?? null) && trim($consumer['description']) !== ''
                ? trim($consumer['description'])
                : null,
            scopes: $this->normalizeStringList((array) ($consumer['scopes'] ?? [])),
            operations: $this->normalizeStringList((array) ($consumer['allowed_operations'] ?? [])),
            ownerEmailGrants: $this->normalizeEmailList((array) ($consumer['allowed_owner_emails'] ?? [])),
            teamCodeGrants: $this->normalizeLowercaseList((array) ($consumer['allowed_team_codes'] ?? [])),
            sectorCodeGrants: $this->normalizeLowercaseList((array) ($consumer['allowed_sector_codes'] ?? [])),
            eventSourceGrants: $this->normalizeStringList((array) ($consumer['allowed_event_sources'] ?? [])),
            allowedIps: $this->normalizeStringList((array) ($consumer['allowed_ips'] ?? [])),
            allowedCidrs: $this->normalizeStringList((array) ($consumer['allowed_cidrs'] ?? [])),
            capabilities: $this->normalizeCapabilities((array) ($consumer['capabilities'] ?? []), $sourceSystem),
        );
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    public function normalizeStringList(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => is_string($value) ? trim($value) : '',
            $values,
        ), static fn (string $value): bool => $value !== '')));
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    public function normalizeLowercaseList(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => is_string($value) ? mb_strtolower(trim($value)) : '',
            $values,
        ), static fn (string $value): bool => $value !== '')));
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    public function normalizeEmailList(array $values): array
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

    private function normalizeCode(mixed $value): string
    {
        return is_string($value) ? mb_strtolower(trim($value)) : '';
    }
}
