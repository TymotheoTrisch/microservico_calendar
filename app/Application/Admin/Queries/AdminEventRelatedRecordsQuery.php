<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class AdminEventRelatedRecordsQuery
{
    public function eventLink(string $eventId): ?EventLinkModel
    {
        return EventLinkModel::query()
            ->where('calendar_event_id', $eventId)
            ->where('provider', 'microsoft_graph')
            ->latest('updated_at')
            ->first();
    }

    public function latestSyncJob(string $eventId, object $event): ?SyncJobModel
    {
        $accountId = (string) ($event->calendarAccountId ?? '');
        $providerEventId = (string) ($event->externalReference ?? '');

        $candidates = [
            $this->latestSyncJobMatching(fn (Builder $query) => $query->where('payload->event_id', $eventId)),
            $this->latestSyncJobMatching(fn (Builder $query) => $query->where('payload->calendar_event_id', $eventId)),
        ];

        if ($accountId !== '') {
            $candidates[] = $this->latestSyncJobMatching(fn (Builder $query) => $query->where('calendar_account_id', $accountId));
            $candidates[] = $this->latestSyncJobMatching(fn (Builder $query) => $query->where('payload->calendar_account_id', $accountId));
        }

        if ($providerEventId !== '') {
            $candidates[] = $this->latestSyncJobMatching(fn (Builder $query) => $query->where('payload->provider_event_id', $providerEventId));
        }

        /** @var SyncJobModel|null $latest */
        $latest = $this->latestModelBy($candidates, ['updated_at', 'created_at']);

        return $latest;
    }

    public function latestAccountSyncJob(object $event): ?SyncJobModel
    {
        $accountId = (string) ($event->calendarAccountId ?? '');

        if ($accountId === '') {
            return null;
        }

        return SyncJobModel::query()
            ->where('calendar_account_id', $accountId)
            ->whereIn('job_type', ['sync_full_account', 'sync_incremental_account', 'sync_range_account'])
            ->where('status', '!=', 'superseded')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    public function latestIntegrationError(string $eventId, object $event): ?IntegrationErrorModel
    {
        $providerEventId = (string) ($event->externalReference ?? '');

        $candidates = [
            $this->latestIntegrationErrorMatching(
                fn (Builder $query) => $query->where('entity_type', 'calendar_event')->where('entity_id', $eventId)
            ),
            $this->latestIntegrationErrorMatching(fn (Builder $query) => $query->where('payload->event_id', $eventId)),
            $this->latestIntegrationErrorMatching(fn (Builder $query) => $query->where('payload->calendar_event_id', $eventId)),
        ];

        if ($providerEventId !== '') {
            $candidates[] = $this->latestIntegrationErrorMatching(fn (Builder $query) => $query->where('payload->provider_event_id', $providerEventId));
        }

        /** @var IntegrationErrorModel|null $latest */
        $latest = $this->latestModelBy($candidates, ['occurred_at', 'created_at']);

        return $latest;
    }

    public function latestAuditLog(string $eventId, object $event): ?AuditLogModel
    {
        $accountId = (string) ($event->calendarAccountId ?? '');
        $providerEventId = (string) ($event->externalReference ?? '');

        $candidates = [
            $this->latestAuditLogMatching(
                fn (Builder $query) => $query->where('entity_type', 'calendar_event')->where('entity_id', $eventId)
            ),
            $this->latestAuditLogMatching(fn (Builder $query) => $query->where('metadata->event_id', $eventId)),
            $this->latestAuditLogMatching(fn (Builder $query) => $query->where('metadata->calendar_event_id', $eventId)),
        ];

        if ($accountId !== '') {
            $candidates[] = $this->latestAuditLogMatching(
                fn (Builder $query) => $query->where('entity_type', 'calendar_account')->where('entity_id', $accountId)
            );
            $candidates[] = $this->latestAuditLogMatching(fn (Builder $query) => $query->where('metadata->calendar_account_id', $accountId));
        }

        if ($providerEventId !== '') {
            $candidates[] = $this->latestAuditLogMatching(fn (Builder $query) => $query->where('metadata->provider_event_id', $providerEventId));
        }

        /** @var AuditLogModel|null $latest */
        $latest = $this->latestModelBy($candidates, ['created_at']);

        return $latest;
    }

    /**
     * @param  callable(Builder): void  $scope
     */
    private function latestSyncJobMatching(callable $scope): ?SyncJobModel
    {
        $query = SyncJobModel::query()
            ->where('status', '!=', 'superseded');

        $scope($query);

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * @param  callable(Builder): void  $scope
     */
    private function latestIntegrationErrorMatching(callable $scope): ?IntegrationErrorModel
    {
        $query = IntegrationErrorModel::query();

        $scope($query);

        return $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * @param  callable(Builder): void  $scope
     */
    private function latestAuditLogMatching(callable $scope): ?AuditLogModel
    {
        $query = AuditLogModel::query();

        $scope($query);

        return $query
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * @param  array<int, Model|null>  $candidates
     * @param  array<int, string>  $columns
     */
    private function latestModelBy(array $candidates, array $columns): ?Model
    {
        $models = array_values(array_filter($candidates));

        usort($models, function (Model $left, Model $right) use ($columns): int {
            foreach ($columns as $column) {
                $leftValue = $this->sortableTimestamp($left->getAttribute($column));
                $rightValue = $this->sortableTimestamp($right->getAttribute($column));

                if ($leftValue !== $rightValue) {
                    return $rightValue <=> $leftValue;
                }
            }

            return 0;
        });

        return $models[0] ?? null;
    }

    private function sortableTimestamp(mixed $value): float
    {
        if ($value instanceof DateTimeInterface) {
            return (float) $value->format('U.u');
        }

        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) (strtotime((string) $value) ?: 0);
    }
}
