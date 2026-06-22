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
        // Authorization is resource based; source_system remains functional/audit context.
    }

    public function assertGraphLinkedPatchHasActiveGraphLink(CalendarEvent $event): void
    {
        $link = $this->eventLinkRepository->findByEventAndProvider($event->id, self::GRAPH_PROVIDER);

        if ($link === null) {
            return;
        }

        if (
            trim($link->providerEventId) !== ''
            && in_array($link->linkStatus, self::ACTIVE_GRAPH_LINK_STATUSES, true)
        ) {
            return;
        }

        throw ValidationException::withMessages([
            'event_id' => [
                'Graph-backed events require an active Microsoft Graph event_link before PATCH. Check publication_diagnostics and repair or publish the event before updating it.',
            ],
        ]);
    }
}
