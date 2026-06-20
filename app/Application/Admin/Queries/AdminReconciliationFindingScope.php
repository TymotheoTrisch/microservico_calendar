<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use Illuminate\Database\Eloquent\Builder;

final readonly class AdminReconciliationFindingScope
{
    public function __construct(
        private AdminCalendarAccessService $calendarAccess,
    ) {
    }

    public function query(): Builder
    {
        return $this->apply(CalendarEventReconciliationFindingModel::query());
    }

    public function apply(Builder $query): Builder
    {
        return $query->where(function (Builder $scope): void {
            $scope->where(fn (Builder $account) => $this->calendarAccess->applyReadableAccountIdScope($account, 'calendar_account_id'))
                ->orWhereHas('event', fn (Builder $event) => $this->calendarAccess->applyReadableEvents($event));
        });
    }
}
