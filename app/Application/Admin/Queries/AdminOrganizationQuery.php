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

final class AdminOrganizationQuery extends AdminOperationsQuerySupport
{
    public function get(array $filters = []): array
    {
        $baseQuery = $this->accountsBaseQuery($filters);

        return [
            'teams' => (clone $baseQuery)
                ->reorder()
                ->whereNotNull('team_code')
                ->where('team_code', '!=', '')
                ->selectRaw('team_code, max(team_name) as team_name, count(*) as accounts_count')
                ->groupBy('team_code')
                ->orderBy('team_code')
                ->get()
                ->map(fn (CalendarAccountModel $account): array => [
                    'team_code' => $account->getAttribute('team_code'),
                    'team_name' => $account->getAttribute('team_name'),
                    'accounts_count' => (int) $account->getAttribute('accounts_count'),
                ])
                ->all(),
            'sectors' => (clone $baseQuery)
                ->reorder()
                ->whereNotNull('sector_code')
                ->where('sector_code', '!=', '')
                ->selectRaw('sector_code, max(sector_name) as sector_name, count(*) as accounts_count')
                ->groupBy('sector_code')
                ->orderBy('sector_code')
                ->get()
                ->map(fn (CalendarAccountModel $account): array => [
                    'sector_code' => $account->getAttribute('sector_code'),
                    'sector_name' => $account->getAttribute('sector_name'),
                    'accounts_count' => (int) $account->getAttribute('accounts_count'),
                ])
                ->all(),
            'resolution' => [
                'resolved' => (clone $this->accountsBaseQuery([]))->where('organization_resolution_status', 'resolved')->count(),
                'pending' => (clone $this->accountsBaseQuery([]))->where('organization_resolution_status', 'pending')->count(),
                'conflict' => (clone $this->accountsBaseQuery([]))->where('organization_resolution_status', 'conflict')->count(),
            ],
        ];
    }
}