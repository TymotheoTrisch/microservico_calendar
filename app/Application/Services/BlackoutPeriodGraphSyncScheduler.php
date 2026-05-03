<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Jobs\DispatchCreateBlackoutPeriodGraphEventJob;
use App\Jobs\DispatchDeleteBlackoutPeriodGraphEventJob;
use App\Jobs\DispatchUpdateBlackoutPeriodGraphEventJob;
use Illuminate\Validation\ValidationException;

class BlackoutPeriodGraphSyncScheduler
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
    ) {
    }

    public function scheduleForCreatedEvent(CalendarEvent $event): void
    {
        if (! $this->isBlackoutPeriodEvent($event) || $event->sourceSystem === 'microsoft_graph') {
            return;
        }

        if (! $this->isPublishingEnabled($event)) {
            return;
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_blackout_period_create',
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => 'create',
            ],
            calendarAccountId: $event->calendarAccountId,
        );

        DispatchCreateBlackoutPeriodGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);
    }

    public function scheduleForUpdatedEvent(CalendarEvent $previousEvent, CalendarEvent $updatedEvent): void
    {
        if ($updatedEvent->sourceSystem === 'microsoft_graph') {
            return;
        }

        $wasBlackout = $this->isBlackoutPeriodEvent($previousEvent);
        $isBlackout = $this->isBlackoutPeriodEvent($updatedEvent);

        if ($wasBlackout && $isBlackout && $this->isPublishingEnabled($updatedEvent)) {
            $syncJob = $this->syncJobWriteRepository->createPending(
                jobType: 'graph_blackout_period_update',
                sourceSystem: $updatedEvent->sourceSystem,
                provider: 'microsoft_graph',
                payload: [
                    'event_id' => $updatedEvent->id,
                    'calendar_account_id' => $updatedEvent->calendarAccountId,
                    'operation' => 'update',
                ],
                calendarAccountId: $updatedEvent->calendarAccountId,
            );

            DispatchUpdateBlackoutPeriodGraphEventJob::dispatch($updatedEvent->id, $syncJob->id, $updatedEvent->sourceSystem);

            return;
        }

        if ($wasBlackout && ! $isBlackout) {
            $syncJob = $this->syncJobWriteRepository->createPending(
                jobType: 'graph_blackout_period_delete',
                sourceSystem: $previousEvent->sourceSystem,
                provider: 'microsoft_graph',
                payload: [
                    'event_id' => $previousEvent->id,
                    'calendar_account_id' => $previousEvent->calendarAccountId,
                    'operation' => 'delete',
                ],
                calendarAccountId: $previousEvent->calendarAccountId,
            );

            DispatchDeleteBlackoutPeriodGraphEventJob::dispatch($previousEvent->id, $syncJob->id, $previousEvent->sourceSystem);

            return;
        }

        if (! $wasBlackout && $isBlackout && $this->isPublishingEnabled($updatedEvent)) {
            $syncJob = $this->syncJobWriteRepository->createPending(
                jobType: 'graph_blackout_period_create',
                sourceSystem: $updatedEvent->sourceSystem,
                provider: 'microsoft_graph',
                payload: [
                    'event_id' => $updatedEvent->id,
                    'calendar_account_id' => $updatedEvent->calendarAccountId,
                    'operation' => 'create',
                ],
                calendarAccountId: $updatedEvent->calendarAccountId,
            );

            DispatchCreateBlackoutPeriodGraphEventJob::dispatch($updatedEvent->id, $syncJob->id, $updatedEvent->sourceSystem);
        }
    }

    public function scheduleForDeletedEvent(CalendarEvent $event): void
    {
        if (! $this->isBlackoutPeriodEvent($event) || $event->sourceSystem === 'microsoft_graph') {
            return;
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_blackout_period_delete',
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => 'delete',
            ],
            calendarAccountId: $event->calendarAccountId,
        );

        DispatchDeleteBlackoutPeriodGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);
    }

    private function isBlackoutPeriodEvent(CalendarEvent $event): bool
    {
        return $event->eventType === EventType::BLACKOUT_PERIOD;
    }

    private function isPublishingEnabled(CalendarEvent $event): bool
    {
        $calendarAccountId = $event->calendarAccountId;

        if ($calendarAccountId === null) {
            throw ValidationException::withMessages([
                'calendar_account_id' => ['The calendar_account_id field is required for blackout_period events.'],
            ]);
        }

        $account = $this->calendarAccountRepository->findById($calendarAccountId);

        if ($account === null) {
            throw ValidationException::withMessages([
                'calendar_account_id' => ['The provided calendar_account_id does not exist.'],
            ]);
        }

        return $account->syncEnabled;
    }
}

