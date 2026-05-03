<?php

namespace App\Application\Services;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\Shared\Entities\SyncJob;
use App\Jobs\DispatchCreateCalendarGlobalGraphEventJob;
use App\Jobs\DispatchDeleteCalendarGlobalGraphEventJob;
use App\Jobs\DispatchUpdateCalendarGlobalGraphEventJob;
use Illuminate\Validation\ValidationException;

class CalendarGlobalGraphSyncScheduler
{
    public function __construct(
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
    ) {
    }

    public function scheduleForCreatedEvent(CalendarEvent $event): void
    {
        if (! $this->isCalendarGlobalSource($event->sourceSystem)) {
            return;
        }

        $this->assertCalendarAccount($event);

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_calendar_global_create',
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => 'create',
            ],
            calendarAccountId: $event->calendarAccountId,
        );

        DispatchCreateCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);
    }

    public function scheduleForUpdatedEvent(CalendarEvent $previousEvent, CalendarEvent $updatedEvent): void
    {
        if (! $this->isCalendarGlobalSource($updatedEvent->sourceSystem)) {
            return;
        }

        $this->assertCalendarAccount($updatedEvent);

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_calendar_global_update',
            sourceSystem: $updatedEvent->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $updatedEvent->id,
                'calendar_account_id' => $updatedEvent->calendarAccountId,
                'operation' => 'update',
            ],
            calendarAccountId: $updatedEvent->calendarAccountId,
        );

        DispatchUpdateCalendarGlobalGraphEventJob::dispatch($updatedEvent->id, $syncJob->id, $updatedEvent->sourceSystem);
    }

    public function scheduleForDeletedEvent(CalendarEvent $event): ?SyncJob
    {
        if (! $this->isCalendarGlobalSource($event->sourceSystem)) {
            return null;
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_calendar_global_delete',
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => 'delete',
            ],
            calendarAccountId: $event->calendarAccountId,
        );

        DispatchDeleteCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function isCalendarGlobalSource(string $sourceSystem): bool
    {
        return $sourceSystem === 'calendar_global';
    }

    private function assertCalendarAccount(CalendarEvent $event): void
    {
        if ($event->calendarAccountId !== null) {
            return;
        }

        throw ValidationException::withMessages([
            'calendar_account_id' => ['The calendar_account_id field is required for calendar_global events.'],
        ]);
    }
}
