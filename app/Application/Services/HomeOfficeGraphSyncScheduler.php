<?php

namespace App\Application\Services;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Jobs\DispatchCreateHomeOfficeGraphEventJob;
use App\Jobs\DispatchDeleteHomeOfficeGraphEventJob;
use App\Jobs\DispatchUpdateHomeOfficeGraphEventJob;
use Illuminate\Validation\ValidationException;

class HomeOfficeGraphSyncScheduler
{
    public function __construct(
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
    ) {
    }

    public function scheduleForCreatedEvent(CalendarEvent $event): void
    {
        if (! $this->isHomeOfficeSource($event->sourceSystem) || ! $this->isHomeOfficeEvent($event)) {
            return;
        }

        $this->assertCalendarAccountForHomeOffice($event);

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_home_office_create',
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => 'create',
            ],
            calendarAccountId: $event->calendarAccountId,
        );

        DispatchCreateHomeOfficeGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);
    }

    public function scheduleForUpdatedEvent(CalendarEvent $previousEvent, CalendarEvent $updatedEvent): void
    {
        if (! $this->isHomeOfficeSource($updatedEvent->sourceSystem)) {
            return;
        }

        $wasHomeOffice = $this->isHomeOfficeEvent($previousEvent);
        $isHomeOffice = $this->isHomeOfficeEvent($updatedEvent);

        if ($wasHomeOffice && $isHomeOffice) {
            $this->assertCalendarAccountForHomeOffice($updatedEvent);

            $syncJob = $this->syncJobWriteRepository->createPending(
                jobType: 'graph_home_office_update',
                sourceSystem: $updatedEvent->sourceSystem,
                provider: 'microsoft_graph',
                payload: [
                    'event_id' => $updatedEvent->id,
                    'calendar_account_id' => $updatedEvent->calendarAccountId,
                    'operation' => 'update',
                ],
                calendarAccountId: $updatedEvent->calendarAccountId,
            );

            DispatchUpdateHomeOfficeGraphEventJob::dispatch($updatedEvent->id, $syncJob->id, $updatedEvent->sourceSystem);

            return;
        }

        if ($wasHomeOffice && ! $isHomeOffice) {
            $syncJob = $this->syncJobWriteRepository->createPending(
                jobType: 'graph_home_office_delete',
                sourceSystem: $previousEvent->sourceSystem,
                provider: 'microsoft_graph',
                payload: [
                    'event_id' => $previousEvent->id,
                    'calendar_account_id' => $previousEvent->calendarAccountId,
                    'operation' => 'delete',
                ],
                calendarAccountId: $previousEvent->calendarAccountId,
            );

            DispatchDeleteHomeOfficeGraphEventJob::dispatch($previousEvent->id, $syncJob->id, $previousEvent->sourceSystem);

            return;
        }

        if (! $wasHomeOffice && $isHomeOffice) {
            $this->assertCalendarAccountForHomeOffice($updatedEvent);

            $syncJob = $this->syncJobWriteRepository->createPending(
                jobType: 'graph_home_office_create',
                sourceSystem: $updatedEvent->sourceSystem,
                provider: 'microsoft_graph',
                payload: [
                    'event_id' => $updatedEvent->id,
                    'calendar_account_id' => $updatedEvent->calendarAccountId,
                    'operation' => 'create',
                ],
                calendarAccountId: $updatedEvent->calendarAccountId,
            );

            DispatchCreateHomeOfficeGraphEventJob::dispatch($updatedEvent->id, $syncJob->id, $updatedEvent->sourceSystem);
        }
    }

    public function scheduleForDeletedEvent(CalendarEvent $event): void
    {
        if (! $this->isHomeOfficeSource($event->sourceSystem) || ! $this->isHomeOfficeEvent($event)) {
            return;
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_home_office_delete',
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => 'delete',
            ],
            calendarAccountId: $event->calendarAccountId,
        );

        DispatchDeleteHomeOfficeGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);
    }

    private function isHomeOfficeEvent(CalendarEvent $event): bool
    {
        return in_array($event->eventType, [EventType::HOME_OFFICE, EventType::HOLIDAY], true);
    }

    private function isHomeOfficeSource(string $sourceSystem): bool
    {
        return $sourceSystem === 'home_office';
    }

    private function assertCalendarAccountForHomeOffice(CalendarEvent $event): void
    {
        if ($event->calendarAccountId !== null) {
            return;
        }

        throw ValidationException::withMessages([
            'calendar_account_id' => ['The calendar_account_id field is required for home_office events.'],
        ]);
    }
}
