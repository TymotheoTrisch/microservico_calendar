<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Support\AdminOperationsPaginator;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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
        $operatorAccounts = $includeGovernance
            ? CalendarAccountModel::query()
                ->with('accessProfile')
                ->where('panel_access_enabled', true)
                ->where('panel_access_status', 'active')
                ->orderBy('owner_email')
                ->get()
            : collect();

        return [
            'items' => $accounts->map(function (CalendarAccountModel $account) use ($operatorAccounts, $latestJobs, $checkpoints, $includeGovernance, $includePanelAccess): array {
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
