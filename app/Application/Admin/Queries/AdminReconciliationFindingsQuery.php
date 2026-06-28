<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;

final readonly class AdminReconciliationFindingsQuery
{
    public function __construct(
        private AdminReconciliationFindingScope $scope,
        private AdminReconciliationRelatedRecordsQuery $relatedRecords,
        private AdminReconciliationReadModelMapper $mapper,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function findings(array $filters): array
    {
        $query = $this->scope->query()->with(['event', 'account']);
        $this->applyFilters($query, $filters);

        return $this->paginate(
            $query->orderByRaw("case severity when 'critical' then 4 when 'error' then 3 when 'warning' then 2 else 1 end desc")
                ->orderByDesc('detected_at')
                ->orderByDesc('updated_at'),
            $filters,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function finding(string $id): ?array
    {
        $finding = $this->scope->query()->with(['event', 'account'])->find($id);

        if (! $finding instanceof CalendarEventReconciliationFindingModel) {
            return null;
        }

        $eventId = (string) ($finding->getAttribute('calendar_event_id') ?? '');
        $latestJobs = $this->relatedRecords->latestJobsByEventId($eventId !== '' ? [$eventId] : []);

        return $this->mapper->finding($finding, $latestJobs[$eventId] ?? null);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        foreach (['status', 'severity', 'finding_code', 'recommended_action', 'calendar_account_id', 'calendar_event_id'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['owner_email'] ?? null) !== null && $filters['owner_email'] !== '') {
            $query->whereRaw('lower(owner_email) like ?', ['%'.mb_strtolower((string) $filters['owner_email']).'%']);
        }

        if (($filters['source_system'] ?? null) !== null && $filters['source_system'] !== '') {
            $sourceSystem = (string) $filters['source_system'];
            $query->where(function (Builder $inner) use ($sourceSystem): void {
                $inner->whereHas('event', fn (Builder $event): Builder => $event->where('source_system', $sourceSystem))
                    ->orWhereHas('account', fn (Builder $account): Builder => $account->where('source_system', $sourceSystem));
            });
        }

        if (($filters['search'] ?? null) !== null && $filters['search'] !== '') {
            $search = '%'.mb_strtolower((string) $filters['search']).'%';
            $query->where(function (Builder $inner) use ($search): void {
                $inner->whereRaw('lower(finding_code) like ?', [$search])
                    ->orWhereRaw('lower(recommended_action) like ?', [$search])
                    ->orWhereRaw('lower(owner_email) like ?', [$search])
                    ->orWhereRaw('lower(cast(evidence as text)) like ?', [$search]);
            });
        }

        if (($filters['only_auto_repairable'] ?? false) === true) {
            $query->where('auto_repairable', true)->where('safe_to_run', true);
        }

        if (($filters['manual_review_only'] ?? false) === true) {
            $query->where(function (Builder $inner): void {
                $inner->where('auto_repairable', false)->orWhere('safe_to_run', false);
            });
        }
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function paginate(Builder $query, array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();
        $findings = $query
            ->forPage($page, $perPage)
            ->get();
        $latestJobs = $this->relatedRecords->latestJobsByEventId(
            $findings
                ->pluck('calendar_event_id')
                ->filter()
                ->map(static fn ($id): string => (string) $id)
                ->values()
                ->all(),
        );

        return [
            'items' => $findings
                ->map(fn (CalendarEventReconciliationFindingModel $finding): array => $this->mapper->finding(
                    $finding,
                    $latestJobs[(string) $finding->getAttribute('calendar_event_id')] ?? null,
                ))
                ->values()
                ->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }
}
