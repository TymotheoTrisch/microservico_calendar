<?php

namespace App\Application\Services;

use App\Application\Contracts\GraphEventProviderInterface;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphCalendarClient;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;

class GraphRangeSyncRunner
{
    public function __construct(
        private readonly GraphEventProviderInterface $graphEventProvider,
        private readonly GraphEventApplyService $graphEventApplyService,
    ) {
    }

    public function run(
        CalendarAccount $account,
        string $sourceSystem,
        string $userId,
        string $startsAt,
        string $endsAt,
        int $top,
        GraphRangeSyncProgress $progress,
    ): void {
        $graphEvents = $this->graphEventProvider->listEventsByRange(new GraphListEventsRequest(
            userId: $userId,
            calendarId: $account->providerCalendarId,
            startDateTime: $startsAt,
            endDateTime: $endsAt,
            sourceSystem: $sourceSystem,
            top: $top,
        ));

        $progress->rangeItemCount = count($graphEvents);

        foreach ($graphEvents as $graphEvent) {
            if (MicrosoftGraphCalendarClient::requiresDeltaHydration($graphEvent)) {
                $graphEvent = $this->graphEventProvider->getEvent(new GraphGetEventRequest(
                    userId: $userId,
                    calendarId: $account->providerCalendarId,
                    providerEventId: $graphEvent->providerEventId,
                    sourceSystem: $sourceSystem,
                ));
                $progress->hydrationGetCount++;
            }

            $progress->processedCount += $this->graphEventApplyService
                ->apply($account, $sourceSystem, $graphEvent)
                ->processedCount;
        }
    }
}
