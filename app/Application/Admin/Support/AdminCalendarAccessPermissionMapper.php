<?php

namespace App\Application\Admin\Support;

use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;

final class AdminCalendarAccessPermissionMapper
{
    public function __construct(private readonly AdminCalendarAccessProfileService $profiles)
    {
    }

    public function profileCan(?AdminCalendarAccessProfileModel $profile, string $mode, string $scope): bool
    {
        if (! $profile instanceof AdminCalendarAccessProfileModel || ! $this->profiles->profileIsEnabled($profile)) {
            return false;
        }

        $column = sprintf('can_%s_%s', $mode, $scope);

        return (bool) $profile->getAttribute($column);
    }

    /**
     * @return array<int, string>
     */
    public function permissionsForProfile(AdminCalendarAccessProfileModel $profile): array
    {
        $permissions = [];

        foreach (['own', 'team', 'sector', 'global' => 'all'] as $label => $scope) {
            $scopeName = is_string($label) ? $label : $scope;

            if ($this->profileCan($profile, 'read', $scope)) {
                $permissions[] = "calendar.accounts.read.{$scopeName}";
                $permissions[] = "calendar.events.read.{$scopeName}";
                $permissions[] = "calendar.telemetry.read.{$scopeName}";
            }

            if ($this->profileCan($profile, 'write', $scope)) {
                $permissions[] = "calendar.accounts.write.{$scopeName}";
                $permissions[] = "calendar.events.write.{$scopeName}";
                $permissions[] = "calendar.sync.execute.{$scopeName}";
                $permissions[] = "calendar.sync.recover.{$scopeName}";
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @return array<int, string>
     */
    public function adminPermissionsForProfile(?AdminCalendarAccessProfileModel $profile): array
    {
        if (! $profile instanceof AdminCalendarAccessProfileModel || ! $this->profiles->profileIsEnabled($profile)) {
            return [
                AdminPermissionCatalog::DASHBOARD_READ,
                AdminPermissionCatalog::HEALTH_READ,
            ];
        }

        $permissions = [
            AdminPermissionCatalog::DASHBOARD_READ,
            AdminPermissionCatalog::HEALTH_READ,
            AdminPermissionCatalog::EVENTS_READ,
            AdminPermissionCatalog::EVENTS_INSPECT,
            AdminPermissionCatalog::RECONCILIATION_READ,
            AdminPermissionCatalog::GRAPH_READ,
            AdminPermissionCatalog::JOBS_READ,
            AdminPermissionCatalog::AUDIT_READ,
            AdminPermissionCatalog::SYNC_READ,
            AdminPermissionCatalog::SECURITY_READ,
            AdminPermissionCatalog::SESSIONS_MANAGE,
            AdminPermissionCatalog::CALENDAR_ACCESS_MANAGE,
            AdminPermissionCatalog::TOKENS_MANAGE,
            AdminPermissionCatalog::CONSUMERS_MANAGE,
        ];

        if ($this->profileCan($profile, 'write', 'own')
            || $this->profileCan($profile, 'write', 'team')
            || $this->profileCan($profile, 'write', 'sector')
            || $this->profileCan($profile, 'write', 'all')) {
            $permissions[] = AdminPermissionCatalog::EVENTS_REPROCESS;
            $permissions[] = AdminPermissionCatalog::EVENTS_REHYDRATE;
            $permissions[] = AdminPermissionCatalog::EVENTS_REPAIR;
            $permissions[] = AdminPermissionCatalog::RECONCILIATION_EXECUTE;
            $permissions[] = AdminPermissionCatalog::RECONCILIATION_IGNORE;
            $permissions[] = AdminPermissionCatalog::JOBS_RETRY;
            $permissions[] = AdminPermissionCatalog::SYNC_EXECUTE;
        }

        return array_values(array_unique($permissions));
    }
}
