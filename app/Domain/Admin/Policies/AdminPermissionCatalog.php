<?php

namespace App\Domain\Admin\Policies;

final class AdminPermissionCatalog
{
    public const DASHBOARD_READ = 'admin.dashboard.read';
    public const HEALTH_READ = 'admin.health.read';
    public const EVENTS_READ = 'admin.events.read';
    public const EVENTS_INSPECT = 'admin.events.inspect';
    public const GRAPH_READ = 'admin.graph.read';
    public const JOBS_READ = 'admin.jobs.read';
    public const JOBS_RETRY = 'admin.jobs.retry';
    public const AUDIT_READ = 'admin.audit.read';
    public const SYNC_READ = 'admin.sync.read';
    public const SYNC_EXECUTE = 'admin.sync.execute';
    public const TOKENS_MANAGE = 'admin.tokens.manage';
    public const CONSUMERS_MANAGE = 'admin.consumers.manage';

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return [
            self::DASHBOARD_READ,
            self::HEALTH_READ,
            self::EVENTS_READ,
            self::EVENTS_INSPECT,
            self::GRAPH_READ,
            self::JOBS_READ,
            self::JOBS_RETRY,
            self::AUDIT_READ,
            self::SYNC_READ,
            self::SYNC_EXECUTE,
            self::TOKENS_MANAGE,
            self::CONSUMERS_MANAGE,
        ];
    }

    /**
     * @param  array<int, string>  $roles
     * @return array<int, string>
     */
    public static function permissionsForRoles(array $roles): array
    {
        if (in_array('platform_admin', $roles, true)) {
            return self::all();
        }

        $permissions = [];

        foreach ($roles as $role) {
            $permissions = array_merge($permissions, match ($role) {
                'operations_admin' => [
                    self::DASHBOARD_READ,
                    self::HEALTH_READ,
                    self::EVENTS_READ,
                    self::EVENTS_INSPECT,
                    self::GRAPH_READ,
                    self::JOBS_READ,
                    self::JOBS_RETRY,
                    self::AUDIT_READ,
                    self::SYNC_READ,
                    self::SYNC_EXECUTE,
                ],
                'support_analyst' => [
                    self::DASHBOARD_READ,
                    self::HEALTH_READ,
                    self::EVENTS_READ,
                    self::EVENTS_INSPECT,
                    self::GRAPH_READ,
                    self::JOBS_READ,
                    self::AUDIT_READ,
                    self::SYNC_READ,
                ],
                'auditor' => [
                    self::EVENTS_READ,
                    self::JOBS_READ,
                    self::AUDIT_READ,
                ],
                'developer_observer' => [
                    self::DASHBOARD_READ,
                    self::HEALTH_READ,
                    self::EVENTS_INSPECT,
                ],
                default => [],
            });
        }

        return array_values(array_unique($permissions));
    }
}
