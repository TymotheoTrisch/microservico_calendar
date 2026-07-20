<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\CalendarAccountModel;


final class AdminAccountsQuery extends AdminOperationsQuerySupport
{
    public function list(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $all = ($filters['all'] ?? false) === true;
        $perPage = $all ? null : max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $includeGovernance = ($filters['include_governance'] ?? false) === true;
        $includePanelAccess = ($filters['include_panel_access'] ?? false) === true;
        $query = $this->accountsBaseQuery($filters)->with('accessProfile');
        $total = (clone $query)->count();
        $accounts = $all ? $query->get() : $query->forPage($page, $perPage)->get();
        $accountIds = $accounts->pluck('id')->map(static fn ($id): string => (string) $id)->values()->all();
        $latestJobs = $this->latestJobsByAccount($accountIds);
        $checkpoints = $this->latestCheckpointsByAccount($accountIds);
        $organizationGroupNames = $this->organizationGroupNames();
        $operatorAccounts = $includeGovernance
            ? CalendarAccountModel::query()
                ->with('accessProfile')
                ->where('panel_access_enabled', true)
                ->where('panel_access_status', 'active')
                ->orderBy('owner_email')
                ->get()
            : collect();

        return [
            'items' => $accounts->map(function (CalendarAccountModel $account) use ($operatorAccounts, $latestJobs, $checkpoints, $includeGovernance, $includePanelAccess, $organizationGroupNames): array {
            $accountId = (string) $account->getAttribute('id');
            $governance = $includeGovernance ? $this->calendarAccess->accountGovernance($account, null, $operatorAccounts, 5) : null;
            $panelAccess = $includePanelAccess ? $this->calendarAccess->panelAccess($account) : null;
            $currentOperatorAccess = $governance['current_operator_access'] ?? $this->calendarAccess->currentOperatorAccess($account);

            return [
            'id' => $account->getAttribute('id'),
            'owner_email' => $account->getAttribute('owner_email'),
            'provider' => $account->getAttribute('provider'),
            'provider_account_id' => $account->getAttribute('provider_account_id'),
            'provider_calendar_id' => $account->getAttribute('provider_calendar_id'),
            'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
            'panel_access_enabled' => (bool) $account->getAttribute('panel_access_enabled'),
            'panel_access_status' => $account->getAttribute('panel_access_status') ?: 'active',
            'panel_access_notes' => $account->getAttribute('panel_access_notes'),
            'last_panel_login_at' => $this->formatDate($account->getAttribute('last_panel_login_at')),
            'entra_object_id' => $account->getAttribute('entra_object_id'),
            'entra_tenant_id' => $account->getAttribute('entra_tenant_id'),
            'calendar_access_profile' => $this->calendarAccess->serializeProfile($this->calendarAccess->profileForAccount($account)),
            'panel_access' => $panelAccess,
            'current_operator_access' => $currentOperatorAccess,
            'last_synced_at' => $this->formatDate($account->getAttribute('last_synced_at')),
            'last_successful_sync_at' => $this->formatDate($account->getAttribute('last_successful_sync_at') ?? $account->getAttribute('last_synced_at')),
            'last_failed_sync_at' => $this->formatDate($account->getAttribute('last_failed_sync_at')),
            'requires_resync' => (bool) $account->getAttribute('requires_resync'),
            'checkpoint_status' => $account->getAttribute('checkpoint_status') ?? 'unknown',
            'sync_mode' => $account->getAttribute('sync_mode'),
            'last_sync_error_code' => $account->getAttribute('last_sync_error_code'),
            'last_sync_error_message' => $this->sanitizer->sanitizeMessage($account->getAttribute('last_sync_error_message')),
            'checkpoint' => $this->mapCheckpoint($checkpoints[$accountId] ?? null),
            'team_code' => $account->getAttribute('team_code'),
            'team_name' => $account->getAttribute('team_name'),
            'sector_code' => $account->getAttribute('sector_code'),
            'sector_name' => $account->getAttribute('sector_name'),
            'leader_email' => $account->getAttribute('leader_email'),
            'organization_resolution_status' => $account->getAttribute('organization_resolution_status'),
            'organization_resolution_source' => $account->getAttribute('organization_resolution_source'),
            'organization_resolved_at' => $this->formatDate($account->getAttribute('organization_resolved_at')),
            'organization_diagnostics' => $this->organizationDiagnostics($account, $organizationGroupNames),
            'created_at' => $this->formatDate($account->getAttribute('created_at')),
            'updated_at' => $this->formatDate($account->getAttribute('updated_at')),
            'deleted_at' => $this->formatDate($account->getAttribute('deleted_at')),
            'latest_job' => $this->mapSyncJob($latestJobs[$accountId] ?? null, false),
            'admin_governance' => $governance,
            ];
        })->values()->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage ?? $total,
                'total' => $total,
                'last_page' => $perPage === null ? 1 : (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function organizationGroupNames(): array
    {
        $names = [];

        CalendarAccountModel::query()
            ->select(['team_code', 'team_name', 'sector_code', 'sector_name'])
            ->get()
            ->each(static function (CalendarAccountModel $account) use (&$names): void {
                foreach ([['team_code', 'team_name'], ['sector_code', 'sector_name']] as [$codeField, $nameField]) {
                    $code = trim((string) $account->getAttribute($codeField));
                    $name = trim((string) $account->getAttribute($nameField));

                    if ($code !== '' && $name !== '') {
                        $names[$code] = $name;
                    }
                }
            });

        return $names;
    }

    /**
     * @param  array<string, string>  $knownNames
     * @return array<string, mixed>
     */
    private function organizationDiagnostics(CalendarAccountModel $account, array $knownNames): array
    {
        $externalIdentifiers = $account->getAttribute('external_identifiers');
        $externalIdentifiers = is_array($externalIdentifiers) ? $externalIdentifiers : [];
        $conflict = is_array($externalIdentifiers['entra_group_conflict'] ?? null)
            ? $externalIdentifiers['entra_group_conflict']
            : [];
        $lastSync = is_array($externalIdentifiers['entra_group_last_sync'] ?? null)
            ? $externalIdentifiers['entra_group_last_sync']
            : [];
        $teamGroups = $this->diagnosticGroups($conflict, 'team', $knownNames);
        $sectorGroups = $this->diagnosticGroups($conflict, 'sector', $knownNames);
        $missingTeam = trim((string) $account->getAttribute('team_code')) === '';
        $missingSector = trim((string) $account->getAttribute('sector_code')) === '';

        if (count($teamGroups) > 1 || count($sectorGroups) > 1) {
            $parts = [];
            if (count($teamGroups) > 1) {
                $parts[] = count($teamGroups).' equipes classificadas';
            }
            if (count($sectorGroups) > 1) {
                $parts[] = count($sectorGroups).' setores candidatos';
            }

            $code = 'multiple_groups';
            $message = 'Vinculo nao realizado: a conta pertence a '.implode(' e ', $parts).'. O TI deve manter apenas o grupo organizacional correto.';
        } elseif ($missingTeam && $missingSector) {
            $code = 'no_classified_groups';
            $message = 'Vinculo nao realizado: nenhum grupo foi reconhecido como equipe ou setor pelas regras configuradas.';
        } elseif ($missingTeam) {
            $code = 'missing_team';
            $message = 'Vinculo parcial: nenhum grupo foi reconhecido como equipe.';
        } elseif ($missingSector) {
            $code = 'missing_sector';
            $message = 'Vinculo parcial: nenhum grupo foi reconhecido como setor.';
        } else {
            $code = 'resolved';
            $message = 'Equipe e setor vinculados.';
        }

        return [
            'code' => $code,
            'message' => $message,
            'has_multiple_groups' => $code === 'multiple_groups',
            'team_groups' => $teamGroups,
            'sector_groups' => $sectorGroups,
            'groups_found' => isset($lastSync['groups_found']) ? (int) $lastSync['groups_found'] : null,
            'sector_resolution_strategy' => $lastSync['sector_resolution_strategy'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $conflict
     * @param  array<string, string>  $knownNames
     * @return array<int, array{id: string, name: string}>
     */
    private function diagnosticGroups(array $conflict, string $type, array $knownNames): array
    {
        $groups = is_array($conflict[$type.'_groups'] ?? null) ? $conflict[$type.'_groups'] : [];
        $groupsById = [];

        foreach ($groups as $group) {
            if (! is_array($group) || trim((string) ($group['id'] ?? '')) === '') {
                continue;
            }
            $id = trim((string) $group['id']);
            $groupsById[$id] = ['id' => $id, 'name' => trim((string) ($group['name'] ?? '')) ?: ($knownNames[$id] ?? $id)];
        }

        foreach ((array) ($conflict[$type.'_group_ids'] ?? []) as $groupId) {
            $id = trim((string) $groupId);
            if ($id !== '' && ! isset($groupsById[$id])) {
                $groupsById[$id] = ['id' => $id, 'name' => $knownNames[$id] ?? $id];
            }
        }

        return array_values($groupsById);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function options(array $filters): array
    {
        $limit = max(1, min(100, (int) ($filters['per_page'] ?? 100)));
        $query = $this->accountsBaseQuery($filters)
            ->select(['id', 'owner_email', 'display_name', 'provider', 'sync_enabled'])
            ->orderBy('owner_email')
            ->limit($limit);

        return [
            'items' => $query->get()
                ->map(static fn (CalendarAccountModel $account): array => [
                    'id' => $account->getAttribute('id'),
                    'owner_email' => $account->getAttribute('owner_email'),
                    'display_name' => $account->getAttribute('display_name'),
                    'provider' => $account->getAttribute('provider'),
                    'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
                ])
                ->values()
                ->all(),
        ];
    }
}
