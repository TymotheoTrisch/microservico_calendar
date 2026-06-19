<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\Actions\AdminCalendarAccessService;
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
            $query->where(function (Builder $scope): void {
                $scope->where(fn (Builder $inner) => $this->calendarAccess->applyReadableAccountIdScope($inner, 'calendar_account_id'))
                    ->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableAccountIdScope($inner, 'payload->calendar_account_id'))
                    ->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope($inner, 'payload->event_id'))
                    ->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope($inner, 'payload->calendar_event_id'));
            });
        }

        return $query;
    }

    public function applyOperationalEntityScope(Builder $query): void
    {
        if ($this->calendarAccess->canReadAll()) {
            return;
        }

        $table = $query->getModel()->getTable();
        $hasPayload = $this->schema->hasColumn($table, 'payload');
        $hasMetadata = $this->schema->hasColumn($table, 'metadata');

        $query->where(function (Builder $scope) use ($hasPayload, $hasMetadata): void {
            $scope->where(fn (Builder $inner) => $this->calendarAccess->applyReadableAccountIdScope(
                $inner->where('entity_type', 'calendar_account'),
                'entity_id',
            ));

            if ($hasMetadata) {
                $scope->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableAccountIdScope($inner, 'metadata->calendar_account_id'));
            }

            if ($hasPayload) {
                $scope->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableAccountIdScope($inner, 'payload->calendar_account_id'));
            }

            $scope->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope(
                $inner->where('entity_type', 'calendar_event'),
                'entity_id',
            ));

            if ($hasMetadata) {
                $scope->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope($inner, 'metadata->event_id'))
                    ->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope($inner, 'metadata->calendar_event_id'));
            }

            if ($hasPayload) {
                $scope->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope($inner, 'payload->event_id'))
                    ->orWhere(fn (Builder $inner) => $this->calendarAccess->applyReadableEventIdScope($inner, 'payload->calendar_event_id'));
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
