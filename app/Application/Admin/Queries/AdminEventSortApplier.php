<?php

namespace App\Application\Admin\Queries;

use Illuminate\Database\Eloquent\Builder;

final class AdminEventSortApplier
{
    public function __construct(private readonly AdminEventPublicationQuerySupport $publication)
    {
    }

    public function apply(Builder $query, string $sort, string $direction): void
    {
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'title' => $query->orderBy('title', $direction),
            'owner_email' => $query->orderBy('owner_email', $direction),
            'source_system' => $query->orderBy('source_system', $direction),
            'status' => $query->orderBy('status', $direction),
            'event_type' => $query->orderBy('event_type', $direction),
            'team_name' => $this->applyOrganizationSort($query, $direction),
            'publication_state' => $query
                ->orderByRaw($this->publication->sortExpression().' '.$direction),
            default => $query->orderBy('starts_at', $direction),
        };
    }

    private function applyOrganizationSort(Builder $query, string $direction): void
    {
        $labelExpression = "lower(coalesce(nullif(team_name, ''), nullif(team_code, '')))";
        $missingExpression = "case when {$labelExpression} is null then 1 else 0 end";

        $query
            ->orderByRaw($missingExpression.' '.$direction)
            ->orderByRaw($labelExpression.' '.$direction);
    }
}
