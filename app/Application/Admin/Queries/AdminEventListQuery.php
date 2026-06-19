<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use Illuminate\Database\Eloquent\Builder;

final class AdminEventListQuery
{
    public function __construct(
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly AdminEventCanonicalMapper $canonical,
        private readonly AdminEventReadModelMapper $mapper,
        private readonly AdminEventPublicationQuerySupport $publication,
        private readonly AdminEventSortApplier $sorts,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $sort = (string) ($filters['sort'] ?? 'starts_at');
        $direction = (string) ($filters['direction'] ?? 'desc');

        $query = $this->publication->applyStateFilters($this->query($filters), $filters);
        $this->sorts->apply($query, $sort, $direction);
        $query->orderBy('updated_at', 'desc')->orderBy('id');
        $total = (clone $query)->count();
        $events = $this->canonical->fromModels(
            $query
                ->forPage($page, $perPage)
                ->get(),
        );
        $items = $events
            ->map(fn ($event): array => $this->mapper->listItem($event))
            ->all();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CalendarEventModel>
     */
    private function query(array $filters): Builder
    {
        $query = $this->calendarAccess->applyReadableEvents(CalendarEventModel::query());

        if (($filters['include_deleted'] ?? false) === true) {
            $query->withTrashed();
        }

        foreach ([
            'owner_email',
            'calendar_account_id',
            'source_system',
            'event_type',
            'status',
            'team_code',
            'sector_code',
            'organization_resolution_status',
        ] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        foreach ([
            'starts_at' => ['from' => 'starts_at_from', 'to' => 'starts_at_to'],
            'created_at' => ['from' => 'created_at_from', 'to' => 'created_at_to'],
            'updated_at' => ['from' => 'updated_at_from', 'to' => 'updated_at_to'],
        ] as $column => $keys) {
            if (isset($filters[$keys['from']])) {
                $query->where($column, '>=', $filters[$keys['from']]);
            }

            if (isset($filters[$keys['to']])) {
                $query->where($column, '<=', $filters[$keys['to']]);
            }
        }

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = mb_strtolower(trim((string) $filters['search']));
            $query->where(function (Builder $query) use ($search): void {
                $query
                    ->whereRaw('lower(title) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(owner_email) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(external_reference) like ?', ['%'.$search.'%'])
                    ->orWhereHas('links', fn (Builder $links) => $links->whereRaw('lower(provider_event_id) like ?', ['%'.$search.'%']));
            });
        }

        return $query;
    }
}
