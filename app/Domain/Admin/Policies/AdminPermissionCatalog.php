<?php

namespace App\Domain\Admin\Policies;

final class AdminPermissionCatalog
{
    public const DASHBOARD_READ = 'admin.dashboard.read';
    public const HEALTH_READ = 'admin.health.read';
    public const EVENTS_READ = 'admin.events.read';
    public const EVENTS_INSPECT = 'admin.events.inspect';
    public const EVENTS_REPROCESS = 'admin.events.reprocess';
    public const EVENTS_REHYDRATE = 'admin.events.rehydrate';
    public const EVENTS_REPAIR = 'admin.events.repair';
    public const RECONCILIATION_READ = 'admin.reconciliation.read';
    public const RECONCILIATION_EXECUTE = 'admin.reconciliation.execute';
    public const RECONCILIATION_IGNORE = 'admin.reconciliation.ignore';
    public const GRAPH_READ = 'admin.graph.read';
    public const JOBS_READ = 'admin.jobs.read';
    public const JOBS_RETRY = 'admin.jobs.retry';
    public const AUDIT_READ = 'admin.audit.read';
    public const SYNC_READ = 'admin.sync.read';
    public const SYNC_EXECUTE = 'admin.sync.execute';
    public const TOKENS_MANAGE = 'admin.tokens.manage';
    public const CONSUMERS_MANAGE = 'admin.consumers.manage';
    public const USERS_MANAGE = 'admin.users.manage';
    public const ROLES_MANAGE = 'admin.roles.manage';
    public const CALENDAR_ACCESS_MANAGE = 'admin.calendar_access.manage';
    public const SESSIONS_MANAGE = 'admin.sessions.manage';
    public const SECURITY_READ = 'admin.security.read';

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
            self::EVENTS_REPROCESS,
            self::EVENTS_REHYDRATE,
            self::EVENTS_REPAIR,
            self::RECONCILIATION_READ,
            self::RECONCILIATION_EXECUTE,
            self::RECONCILIATION_IGNORE,
            self::GRAPH_READ,
            self::JOBS_READ,
            self::JOBS_RETRY,
            self::AUDIT_READ,
            self::SYNC_READ,
            self::SYNC_EXECUTE,
            self::TOKENS_MANAGE,
            self::CONSUMERS_MANAGE,
            self::USERS_MANAGE,
            self::ROLES_MANAGE,
            self::CALENDAR_ACCESS_MANAGE,
            self::SESSIONS_MANAGE,
            self::SECURITY_READ,
        ];
    }

    /**
     * @return array<string, array{display_name: string, description: string, permissions: array<int, string>}>
     */
    public static function defaultRoles(): array
    {
        return [
            'platform_admin' => [
                'display_name' => 'Administrador da plataforma',
                'description' => 'Acesso administrativo completo ao painel e acoes operacionais.',
                'permissions' => self::all(),
            ],
            'operations_viewer' => [
                'display_name' => 'Visualizador operacional',
                'description' => 'Leitura operacional de dashboard, health, eventos, jobs e auditoria.',
                'permissions' => [
                    self::DASHBOARD_READ,
                    self::HEALTH_READ,
                    self::EVENTS_READ,
                    self::EVENTS_INSPECT,
                    self::RECONCILIATION_READ,
                    self::GRAPH_READ,
                    self::JOBS_READ,
                    self::AUDIT_READ,
                    self::SYNC_READ,
                    self::SECURITY_READ,
                ],
            ],
            'sync_operator' => [
                'display_name' => 'Operador de sincronizacao',
                'description' => 'Operacao de jobs, sync e diagnostico de calendario.',
                'permissions' => [
                    self::DASHBOARD_READ,
                    self::HEALTH_READ,
                    self::EVENTS_READ,
                    self::EVENTS_INSPECT,
                    self::EVENTS_REPROCESS,
                    self::EVENTS_REHYDRATE,
                    self::RECONCILIATION_READ,
                    self::RECONCILIATION_EXECUTE,
                    self::GRAPH_READ,
                    self::JOBS_READ,
                    self::JOBS_RETRY,
                    self::AUDIT_READ,
                    self::SYNC_READ,
                    self::SYNC_EXECUTE,
                ],
            ],
            'security_admin' => [
                'display_name' => 'Administrador de seguranca',
                'description' => 'Leitura e governanca de seguranca administrativa e consumers.',
                'permissions' => [
                    self::DASHBOARD_READ,
                    self::AUDIT_READ,
                    self::SECURITY_READ,
                    self::USERS_MANAGE,
                    self::ROLES_MANAGE,
                    self::CALENDAR_ACCESS_MANAGE,
                    self::SESSIONS_MANAGE,
                    self::TOKENS_MANAGE,
                    self::CONSUMERS_MANAGE,
                ],
            ],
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
                    self::EVENTS_REPROCESS,
                    self::EVENTS_REHYDRATE,
                    self::EVENTS_REPAIR,
                    self::RECONCILIATION_READ,
                    self::RECONCILIATION_EXECUTE,
                    self::RECONCILIATION_IGNORE,
                    self::GRAPH_READ,
                    self::JOBS_READ,
                    self::JOBS_RETRY,
                    self::AUDIT_READ,
                    self::SYNC_READ,
                    self::SYNC_EXECUTE,
                    self::SECURITY_READ,
                ],
                'support_analyst' => [
                    self::DASHBOARD_READ,
                    self::HEALTH_READ,
                    self::EVENTS_READ,
                    self::EVENTS_INSPECT,
                    self::RECONCILIATION_READ,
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
                'operations_viewer', 'sync_operator', 'security_admin' => self::defaultRoles()[$role]['permissions'],
                default => [],
            });
        }

        return array_values(array_unique($permissions));
    }
}
