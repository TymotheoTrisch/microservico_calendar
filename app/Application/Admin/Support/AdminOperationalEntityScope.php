<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;

final readonly class AdminOperationalEntityScope
{
    public function __construct(
        private AdminCalendarAccessService $calendarAccess,
        private AdminSchemaInspector $schema,
    ) {
    }

    public function jobsBaseQuery(array $filters): Builder
    {
        unset($filters);

        $query = SyncJobModel::query();

        if (! $this->calendarAccess->canReadAll()) {
            $accountIds = $this->calendarAccess->readableAccountIds();
            $eventIds = $this->calendarAccess->applyReadableEvents(CalendarEventModel::query())
                ->pluck('id')
                ->map(static fn ($id): string => (string) $id)
                ->all();

            $query->where(function (Builder $scope) use ($accountIds, $eventIds): void {
                if ($accountIds === [] && $eventIds === []) {
                    $scope->whereRaw('1 = 0');

                    return;
                }

                if ($accountIds !== []) {
                    $scope->orWhereIn('calendar_account_id', $accountIds)
                        ->orWhereIn('payload->calendar_account_id', $accountIds);
                }

                if ($eventIds !== []) {
                    $scope->orWhereIn('payload->event_id', $eventIds)
                        ->orWhereIn('payload->calendar_event_id', $eventIds);
                }
            });
        }

        return $query;
    }

    public function applyOperationalEntityScope(Builder $query): void
    {
        if ($this->calendarAccess->canReadAll()) {
            return;
        }

        $accountIds = $this->calendarAccess->readableAccountIds();
        $eventIds = $this->calendarAccess->applyReadableEvents(CalendarEventModel::query())
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
        $table = $query->getModel()->getTable();
        $hasPayload = $this->schema->hasColumn($table, 'payload');
        $hasMetadata = $this->schema->hasColumn($table, 'metadata');

        $query->where(function (Builder $scope) use ($accountIds, $eventIds, $hasPayload, $hasMetadata): void {
            if ($accountIds === [] && $eventIds === []) {
                $scope->whereRaw('1 = 0');

                return;
            }

            if ($accountIds !== []) {
                $scope->orWhere(fn (Builder $inner) => $inner->where('entity_type', 'calendar_account')->whereIn('entity_id', $accountIds));

                if ($hasMetadata) {
                    $scope->orWhereIn('metadata->calendar_account_id', $accountIds);
                }

                if ($hasPayload) {
                    $scope->orWhereIn('payload->calendar_account_id', $accountIds);
                }
            }

            if ($eventIds !== []) {
                $scope->orWhere(fn (Builder $inner) => $inner->where('entity_type', 'calendar_event')->whereIn('entity_id', $eventIds));

                if ($hasMetadata) {
                    $scope->orWhereIn('metadata->event_id', $eventIds)
                        ->orWhereIn('metadata->calendar_event_id', $eventIds);
                }

                if ($hasPayload) {
                    $scope->orWhereIn('payload->event_id', $eventIds)
                        ->orWhereIn('payload->calendar_event_id', $eventIds);
                }
            }
        });
    }

    public function canReadJob(SyncJobModel $job): bool
    {
        if ($this->calendarAccess->canReadAll()) {
            return true;
        }

        $payload = $job->getAttribute('payload');
        $eventId = AdminOperationsJobSupport::eventIdFromPayload($payload);
        $accountId = (string) ($job->getAttribute('calendar_account_id') ?? (is_array($payload) ? ($payload['calendar_account_id'] ?? '') : ''));

        if ($accountId !== '' && $this->calendarAccess->canReadAccount($accountId)) {
            return true;
        }

        return $eventId !== null && $this->calendarAccess->canReadEvent($eventId);
    }
}
