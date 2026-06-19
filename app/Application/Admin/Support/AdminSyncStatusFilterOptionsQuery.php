<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Database\Eloquent\Builder;

final readonly class AdminSyncStatusFilterOptionsQuery
{
    public function __construct(
        private AdminCalendarAccessService $calendarAccess,
    ) {
    }

    /**
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public function options(): array
    {
        $query = $this->calendarAccess->applyReadableAccounts(CalendarAccountModel::query());

        return [
            'providers' => $this->distinctValueOptions(clone $query, 'provider'),
            'checkpoints' => $this->distinctValueOptions(clone $query, 'checkpoint_status'),
            'teams' => $this->organizationFilterOptions(clone $query, 'team_code', 'team_name'),
            'sectors' => $this->organizationFilterOptions(clone $query, 'sector_code', 'sector_name'),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function distinctValueOptions(Builder $query, string $column): array
    {
        return $query->reorder()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->map(static fn ($value): array => ['value' => (string) $value, 'label' => (string) $value])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function organizationFilterOptions(Builder $query, string $codeColumn, string $nameColumn): array
    {
        return $query->reorder()
            ->whereNotNull($codeColumn)
            ->where($codeColumn, '!=', '')
            ->selectRaw($codeColumn.', max('.$nameColumn.') as label')
            ->groupBy($codeColumn)
            ->orderBy($codeColumn)
            ->get()
            ->map(fn (CalendarAccountModel $account): array => [
                'value' => (string) $account->getAttribute($codeColumn),
                'label' => (string) ($account->getAttribute('label') ?: $account->getAttribute($codeColumn)),
            ])
            ->values()
            ->all();
    }
}
