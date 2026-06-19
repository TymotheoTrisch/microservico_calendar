<?php

namespace App\Application\Admin\Queries;

use Illuminate\Database\Eloquent\Builder;

final class AdminEventPublicationQuerySupport
{
    /**
     * @var array<int, string>
     */
    private array $calendarGlobalGraphJobTypes = [
        'graph_calendar_global_create',
        'graph_calendar_global_update',
        'graph_calendar_global_delete',
        'graph_calendar_global_respond',
        'graph_calendar_global_cancel',
        'graph_calendar_global_forward',
    ];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function applyStateFilters(Builder $query, array $filters): Builder
    {
        if (isset($filters['publication_state'])) {
            $this->applyPublicationStateQueryFilter($query, (string) $filters['publication_state']);
        }

        if (isset($filters['operation_state'])) {
            $this->applyOperationStateQueryFilter($query, (string) $filters['operation_state']);
        }

        return $query;
    }

    public function sortExpression(): string
    {
        $linked = "exists (select 1 from event_links where event_links.calendar_event_id = calendar_events.id and event_links.provider = 'microsoft_graph' and event_links.link_status = 'linked')";
        $updated = "exists (select 1 from event_links where event_links.calendar_event_id = calendar_events.id and event_links.provider = 'microsoft_graph' and event_links.link_status = 'updated')";
        $deleted = "exists (select 1 from event_links where event_links.calendar_event_id = calendar_events.id and event_links.provider = 'microsoft_graph' and event_links.link_status = 'deleted')";
        $job = "select 1 from sync_jobs where sync_jobs.provider = 'microsoft_graph' and sync_jobs.job_type in ('".implode("','", $this->calendarGlobalGraphJobTypes)."') and (sync_jobs.payload->>'event_id' = cast(calendar_events.id as text) or sync_jobs.payload->>'calendar_event_id' = cast(calendar_events.id as text))";

        return "case
            when {$linked} then 'linked'
            when {$updated} then 'updated'
            when {$deleted} then 'deleted'
            when exists ({$job} and sync_jobs.status = 'pending') then 'pending'
            when exists ({$job} and sync_jobs.status = 'processing') then 'processing'
            when exists ({$job} and sync_jobs.status = 'failed' and (sync_jobs.error_code like '%RATE_LIMIT%' or sync_jobs.error_code like '%TRANSIENT%' or sync_jobs.error_code like '%TIMEOUT%')) then 'retrying'
            when exists ({$job} and sync_jobs.status = 'failed') then 'failed'
            when exists ({$job} and sync_jobs.status = 'completed') then 'inconsistent'
            else 'not_applicable'
        end";
    }

    private function applyPublicationStateQueryFilter(Builder $query, string $state): void
    {
        if (in_array($state, ['linked', 'updated', 'deleted'], true)) {
            $query->whereHas('links', function (Builder $links) use ($state): void {
                $links
                    ->where('provider', 'microsoft_graph')
                    ->where('link_status', $state);
            });

            return;
        }

        $query->whereDoesntHave('links', fn (Builder $links) => $links->where('provider', 'microsoft_graph'));

        match ($state) {
            'pending', 'processing' => $this->whereGraphJobStatus($query, [$state]),
            'failed' => $this->whereGraphJobStatus($query, ['failed'], retryable: false),
            'retrying' => $this->whereGraphJobStatus($query, ['failed'], retryable: true),
            'inconsistent' => $this->whereGraphJobStatus($query, ['completed']),
            'not_applicable' => $query->where(function (Builder $scope): void {
                $scope
                    ->whereDoesntHave('links', fn (Builder $links) => $links->where('provider', 'microsoft_graph'))
                    ->whereNotExists(fn ($jobs) => $this->graphJobExistsQuery($jobs));
            }),
            default => null,
        };
    }

    private function applyOperationStateQueryFilter(Builder $query, string $state): void
    {
        match ($state) {
            'pending', 'processing' => $this->whereGraphJobStatus($query, [$state]),
            'failed' => $this->whereGraphJobStatus($query, ['failed'], retryable: false),
            'retrying' => $this->whereGraphJobStatus($query, ['failed'], retryable: true),
            default => null,
        };
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function whereGraphJobStatus(Builder $query, array $statuses, ?bool $retryable = null): void
    {
        $query->whereExists(function ($jobs) use ($statuses, $retryable): void {
            $this->graphJobExistsQuery($jobs);
            $jobs->whereIn('status', $statuses);

            if ($retryable === true) {
                $jobs->where(function ($inner): void {
                    $inner
                        ->where('error_code', 'like', '%RATE_LIMIT%')
                        ->orWhere('error_code', 'like', '%TRANSIENT%')
                        ->orWhere('error_code', 'like', '%TIMEOUT%');
                });
            } elseif ($retryable === false) {
                $jobs->where(function ($inner): void {
                    $inner
                        ->whereNull('error_code')
                        ->orWhere(function ($errors): void {
                            $errors
                                ->where('error_code', 'not like', '%RATE_LIMIT%')
                                ->where('error_code', 'not like', '%TRANSIENT%')
                                ->where('error_code', 'not like', '%TIMEOUT%');
                        });
                });
            }
        });
    }

    private function graphJobExistsQuery(mixed $jobs): mixed
    {
        return $jobs
            ->selectRaw('1')
            ->from('sync_jobs')
            ->where('provider', 'microsoft_graph')
            ->whereIn('job_type', $this->calendarGlobalGraphJobTypes)
            ->whereRaw("(payload->>'event_id' = cast(calendar_events.id as text) or payload->>'calendar_event_id' = cast(calendar_events.id as text))");
    }
}
