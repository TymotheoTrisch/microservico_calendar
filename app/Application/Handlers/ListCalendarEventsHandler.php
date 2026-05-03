<?php

namespace App\Application\Handlers;

use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Application\Services\CanonicalCalendarEventMapper;
use App\Application\Services\EventPublicationDiagnosticsResolver;
use App\Application\Services\EventPublicationResolver;

class ListCalendarEventsHandler
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $repository,
        private readonly CanonicalCalendarEventMapper $mapper,
        private readonly EventPublicationResolver $eventPublicationResolver,
        private readonly EventPublicationDiagnosticsResolver $eventPublicationDiagnosticsResolver,
    ) {
    }

    /**
     * @return array<int, CanonicalCalendarEvent>
     */
    public function handle(CalendarEventQueryFilters $filters): array
    {
        $events = $this->repository->search($filters);

        $canonicalEvents = array_map(
            fn ($event): CanonicalCalendarEvent => $this->mapper->fromDomain($event),
            $events,
        );

        $canonicalEvents = $this->eventPublicationResolver->attachToCanonicalEvents($canonicalEvents);

        return $this->eventPublicationDiagnosticsResolver->attachToCanonicalEvents($canonicalEvents);
    }
}
