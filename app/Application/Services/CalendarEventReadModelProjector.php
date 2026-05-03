<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventReadModelRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use DateTimeImmutable;

class CalendarEventReadModelProjector
{
    public function __construct(
        private readonly CalendarEventReadModelRepositoryInterface $readModelRepository,
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
    ) {
    }

    public function project(CalendarEvent $event): void
    {
        $account = $event->calendarAccountId !== null
            ? $this->calendarAccountRepository->findById($event->calendarAccountId)
            : null;

        $link = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

        $this->readModelRepository->upsert(
            event: $event,
            account: $account,
            providerEventId: $link?->providerEventId,
        );
    }

    public function markDeleted(string $calendarEventId): void
    {
        $this->readModelRepository->markDeleted($calendarEventId, new DateTimeImmutable());
    }
}
