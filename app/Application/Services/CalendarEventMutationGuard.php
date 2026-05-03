<?php

namespace App\Application\Services;

use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use Illuminate\Validation\ValidationException;

class CalendarEventMutationGuard
{
    private const GRAPH_PROVIDER = 'microsoft_graph';

    /**
     * @var array<int, string>
     */
    private const ACTIVE_GRAPH_LINK_STATUSES = ['linked', 'updated'];

    public function __construct(
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
    ) {
    }

    public function assertConsumerCanMutate(CalendarEvent $event, AuthenticatedConsumer $consumer): void
    {
        if ($event->sourceSystem === $consumer->sourceSystem) {
            return;
        }

        throw ValidationException::withMessages([
            'event_id' => [
                sprintf(
                    'The authenticated consumer source_system=%s cannot mutate an event from source_system=%s.',
                    $consumer->sourceSystem,
                    $event->sourceSystem,
                ),
            ],
        ]);
    }

    public function assertCalendarGlobalPatchHasActiveGraphLink(CalendarEvent $event): void
    {
        if ($event->sourceSystem !== 'calendar_global') {
            return;
        }

        $link = $this->eventLinkRepository->findByEventAndProvider($event->id, self::GRAPH_PROVIDER);

        if (
            $link !== null
            && trim($link->providerEventId) !== ''
            && in_array($link->linkStatus, self::ACTIVE_GRAPH_LINK_STATUSES, true)
        ) {
            return;
        }

        throw ValidationException::withMessages([
            'event_id' => [
                'Calendar Global events require an active Microsoft Graph event_link before PATCH. Check publication_diagnostics and repair or publish the event before updating it.',
            ],
        ]);
    }
}
