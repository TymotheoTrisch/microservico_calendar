<?php

namespace App\Application\Handlers;

use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Application\Services\CanonicalCalendarEventMapper;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\EventPublicationDiagnosticsResolver;
use App\Application\Services\EventPublicationResolver;
use App\Support\Exceptions\CalendarEventNotFoundException;

class GetCalendarEventHandler
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $repository,
        private readonly CanonicalCalendarEventMapper $mapper,
        private readonly EventPublicationResolver $eventPublicationResolver,
        private readonly EventPublicationDiagnosticsResolver $eventPublicationDiagnosticsResolver,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
    ) {
    }

    public function handle(string $eventId, AuthenticatedConsumer $consumer): CanonicalCalendarEvent
    {
        $event = $this->repository->findById($eventId);

        if ($event === null) {
            throw new CalendarEventNotFoundException($eventId);
        }

        if (! $this->consumerAuthorizationService->canAccessEvent($consumer, $event)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $event = $this->eventPublicationResolver->attachToCanonicalEvent(
            $this->mapper->fromDomain($event),
        );

        return $this->eventPublicationDiagnosticsResolver->attachToCanonicalEvent($event);
    }
}
