<?php

namespace App\Application\Handlers;

use App\Application\Contracts\CalendarEventReadModelRepositoryInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\CalendarViewOutput;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Application\Services\EventPublicationDiagnosticsResolver;
use App\Application\Services\EventPublicationResolver;
use DateTimeInterface;

class GetCalendarViewHandler
{
    public function __construct(
        private readonly CalendarEventReadModelRepositoryInterface $repository,
        private readonly EventPublicationResolver $eventPublicationResolver,
        private readonly EventPublicationDiagnosticsResolver $eventPublicationDiagnosticsResolver,
    ) {
    }

    public function handle(CalendarEventQueryFilters $filters, bool $includePublicationDetails = true): CalendarViewOutput
    {
        /** @var array<int, CanonicalCalendarEvent> $items */
        $items = $this->repository->search($filters);

        if ($includePublicationDetails) {
            $items = $this->eventPublicationResolver->attachToCanonicalEvents($items);
            $items = $this->eventPublicationDiagnosticsResolver->attachToCanonicalEvents($items);
        }

        return new CalendarViewOutput(
            startsAt: $filters->startsAt?->format(DateTimeInterface::ATOM) ?? '',
            endsAt: $filters->endsAt?->format(DateTimeInterface::ATOM) ?? '',
            items: $items,
        );
    }
}
