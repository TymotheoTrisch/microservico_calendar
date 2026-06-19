<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Database\Eloquent\Builder;

final readonly class AdminSyncStatusAccountQuery
{
    public function __construct(
        private AdminCalendarAccessService $calendarAccess,
        private AdminSyncStatusStateQuery $state,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function accountsBaseQuery(array $filters): Builder
    {
        $query = $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query());

        if (($filters['include_deleted'] ?? false) === true) {
            $query->withTrashed();
        }

        foreach (['owner_email', 'provider', 'team_code', 'sector_code', 'organization_resolution_status'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['checkpoint_status'] ?? '') !== '') {
            $query->where('checkpoint_status', $filters['checkpoint_status']);
        }

        if (($filters['status'] ?? '') === 'active') {
            $query->where('sync_enabled', true);
        } elseif (in_array(($filters['status'] ?? ''), ['inactive', 'disabled'], true)) {
            $query->where('sync_enabled', false);
        }

        if (($filters['sync_enabled'] ?? '') === 'enabled') {
            $query->where('sync_enabled', true);
        } elseif (($filters['sync_enabled'] ?? '') === 'disabled') {
            $query->where('sync_enabled', false);
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(owner_email) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(provider_account_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(provider_calendar_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(team_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(sector_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(team_name) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(sector_name) like ?', ['%'.$search.'%']);
            });
        }

        return $query->orderBy('owner_email');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function syncStatusAccountsBaseQuery(array $filters): Builder
    {
        return $this->state->applySyncStateFilter(
            $this->accountsBaseQuery($filters),
            (string) ($filters['sync_state'] ?? ''),
        );
    }
}
