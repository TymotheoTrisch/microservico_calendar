<?php

namespace App\Application\Services;

use App\Application\DTOs\EntraUserGroup;
use App\Application\DTOs\OrganizationSnapshot;
use App\Support\Enums\OrganizationResolutionSource;
use App\Support\Enums\OrganizationResolutionStatus;
use DateTimeImmutable;

class EntraOrganizationGroupClassifier
{
    /**
     * @param  array<int, EntraUserGroup>  $groups
     */
    public function classify(array $groups): OrganizationSnapshot
    {
        $teams = [];
        $sectors = [];
        $unclassifiedGroups = [];
        $sectorResolutionStrategy = 'classification_rule';

        foreach ($groups as $group) {
            $type = $this->classifyGroup($group);

            if ($type === 'team') {
                $teams[] = $group;
                continue;
            }

            if ($type === 'sector') {
                $sectors[] = $group;
                continue;
            }

            $unclassifiedGroups[] = $group;
        }

        if ($sectors === []) {
            $inferredSectors = $this->inferSectorsFromMailEnabledSecurityGroups($unclassifiedGroups);

            if ($inferredSectors !== []) {
                $sectors = $inferredSectors;
                $sectorResolutionStrategy = 'mail_enabled_security_group';
            }
        }

        if (count($teams) > 1 || count($sectors) > 1) {
            return new OrganizationSnapshot(
                teamCode: null,
                teamName: null,
                sectorCode: null,
                sectorName: null,
                leaderEmail: null,
                externalIdentifiers: [
                    'entra_group_conflict' => [
                        'team_group_ids' => array_map(static fn (EntraUserGroup $group): string => $group->id, $teams),
                        'sector_group_ids' => array_map(static fn (EntraUserGroup $group): string => $group->id, $sectors),
                        'team_groups' => array_map($this->serializeGroup(...), $teams),
                        'sector_groups' => array_map($this->serializeGroup(...), $sectors),
                    ],
                    'entra_group_last_sync' => [
                        'status' => 'conflict',
                        'sector_resolution_strategy' => $sectorResolutionStrategy,
                        'groups_found' => count($groups),
                    ],
                ],
                resolutionStatus: OrganizationResolutionStatus::PENDING,
                resolutionSource: OrganizationResolutionSource::UNRESOLVED,
                resolvedAt: new DateTimeImmutable(),
            );
        }

        if ($teams === [] && $sectors === []) {
            return new OrganizationSnapshot(
                teamCode: null,
                teamName: null,
                sectorCode: null,
                sectorName: null,
                leaderEmail: null,
                externalIdentifiers: [
                    'entra_group_last_sync' => [
                        'status' => 'unresolved',
                        'groups_found' => count($groups),
                    ],
                ],
                resolutionStatus: OrganizationResolutionStatus::PENDING,
                resolutionSource: OrganizationResolutionSource::UNRESOLVED,
                resolvedAt: new DateTimeImmutable(),
            );
        }

        $team = $teams[0] ?? null;
        $sector = $sectors[0] ?? null;

        return new OrganizationSnapshot(
            teamCode: $team?->id,
            teamName: $team?->displayName,
            sectorCode: $sector?->id,
            sectorName: $sector?->displayName,
            leaderEmail: null,
            externalIdentifiers: [
                'entra_group_last_sync' => [
                    'status' => 'resolved',
                    'team_group_id' => $team?->id,
                    'sector_group_id' => $sector?->id,
                    'sector_resolution_strategy' => $sector === null ? null : $sectorResolutionStrategy,
                    'groups_found' => count($groups),
                ],
            ],
            resolutionStatus: OrganizationResolutionStatus::RESOLVED,
            resolutionSource: OrganizationResolutionSource::ENTRA_GROUP,
            resolvedAt: new DateTimeImmutable(),
        );
    }

    private function classifyGroup(EntraUserGroup $group): ?string
    {
        foreach ($this->rules() as $rule) {
            $type = $rule['type'] ?? null;

            if ($type !== 'team' && $type !== 'sector') {
                continue;
            }

            $namePrefix = $rule['name_prefix'] ?? null;

            if (is_string($namePrefix) && $namePrefix !== '' && str_starts_with($group->displayName, $namePrefix)) {
                return $type;
            }

            $nameRegex = $rule['name_regex'] ?? null;

            if (is_string($nameRegex) && $nameRegex !== '' && @preg_match($nameRegex, $group->displayName) === 1) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @return array{id: string, name: string, mail: ?string}
     */
    private function serializeGroup(EntraUserGroup $group): array
    {
        return [
            'id' => $group->id,
            'name' => $group->displayName,
            'mail' => $group->mail,
        ];
    }

    /**
     * @param  array<int, EntraUserGroup>  $groups
     * @return array<int, EntraUserGroup>
     */
    private function inferSectorsFromMailEnabledSecurityGroups(array $groups): array
    {
        return array_values(array_filter(
            $groups,
            static fn (EntraUserGroup $group): bool => $group->securityEnabled === true
                && is_string($group->mail)
                && filter_var(trim($group->mail), FILTER_VALIDATE_EMAIL) !== false,
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rules(): array
    {
        $rules = config('services.entra_organization.group_classification_rules', []);

        return is_array($rules) ? array_values($rules) : [];
    }
}
