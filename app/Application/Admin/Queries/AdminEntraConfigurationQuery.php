<?php

namespace App\Application\Admin\Queries;

final class AdminEntraConfigurationQuery
{
    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $organizationRules = $this->organizationRules();

        return [
            'tenant_configured' => filled(config('services.microsoft_graph.tenant_id')) || filled(config('services.entra.tenant_id')),
            'jwt_audience_configured' => filled(config('admin.entra.expected_audience')),
            'jwks_cache_seconds' => (int) config('admin.entra.jwks_cache_seconds', 3600),
            'graph_client_configured' => filled(config('services.microsoft_graph.client_id')) && filled(config('services.microsoft_graph.client_secret')),
            'organization_resolution' => [
                'enabled' => (bool) config('services.entra_organization.auto_resolution_enabled', true),
                'team_prefixes' => $organizationRules['team_prefixes'],
                'sector_prefixes' => $organizationRules['sector_prefixes'],
                'rules' => $organizationRules['rules'],
                'cache_seconds' => (int) config('services.entra_organization.resolution_cache_seconds', 3600),
            ],
            'secrets_visible' => false,
        ];
    }

    /**
     * @return array{team_prefixes: array<int, string>, sector_prefixes: array<int, string>, rules: array<int, array<string, string>>}
     */
    private function organizationRules(): array
    {
        $rules = config('services.entra_organization.group_classification_rules', []);
        $rules = is_array($rules) ? array_values(array_filter($rules, static fn (mixed $rule): bool => is_array($rule))) : [];
        $sanitizedRules = [];
        $teamPrefixes = [];
        $sectorPrefixes = [];

        foreach ($rules as $rule) {
            $type = $rule['type'] ?? null;

            if ($type !== 'team' && $type !== 'sector') {
                continue;
            }

            $sanitizedRule = ['type' => $type];
            $namePrefix = $rule['name_prefix'] ?? null;
            $nameRegex = $rule['name_regex'] ?? null;

            if (is_string($namePrefix) && trim($namePrefix) !== '') {
                $prefix = trim($namePrefix);
                $sanitizedRule['name_prefix'] = $prefix;

                if ($type === 'team') {
                    $teamPrefixes[] = $prefix;
                } else {
                    $sectorPrefixes[] = $prefix;
                }
            }

            if (is_string($nameRegex) && trim($nameRegex) !== '') {
                $sanitizedRule['name_regex'] = trim($nameRegex);
            }

            $sanitizedRules[] = $sanitizedRule;
        }

        return [
            'team_prefixes' => array_values(array_unique($teamPrefixes)),
            'sector_prefixes' => array_values(array_unique($sectorPrefixes)),
            'rules' => $sanitizedRules,
        ];
    }
}
