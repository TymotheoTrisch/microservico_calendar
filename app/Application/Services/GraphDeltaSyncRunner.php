<?php

namespace App\Application\Services;

use App\Application\Contracts\GraphEventProviderInterface;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;

class GraphDeltaSyncRunner
{
    public function __construct(
        private readonly GraphEventProviderInterface $graphEventProvider,
        private readonly GraphEventApplyService $graphEventApplyService,
        private readonly SyncCheckpointLifecycleService $syncCheckpointLifecycleService,
    ) {
    }

    public function run(
        CalendarAccount $account,
        string $calendarAccountId,
        string $checkpointKey,
        string $syncJobId,
        string $sourceSystem,
        string $mode,
        string $userId,
        GraphDeltaEventsRequest $request,
        int $top,
        GraphDeltaSyncProgress $progress,
    ): void {
        do {
            $deltaResponse = $this->graphEventProvider->listDeltaEvents($request);
            $progress->pageCount += max(1, $deltaResponse->pageCount);
            $progress->deltaItemCount += $deltaResponse->rawItemCount > 0
                ? $deltaResponse->rawItemCount
                : count($deltaResponse->items);
            $progress->hydrationGetCount += $deltaResponse->hydrationGetCount;

            foreach ($deltaResponse->items as $graphEvent) {
                $progress->processedCount += $this->graphEventApplyService
                    ->apply($account, $sourceSystem, $graphEvent)
                    ->processedCount;
            }

            if ($deltaResponse->deltaToken !== null && $deltaResponse->deltaToken !== '') {
                $progress->latestDeltaToken = $deltaResponse->deltaToken;
            }

            if ($deltaResponse->nextToken === null || $deltaResponse->nextToken === '') {
                break;
            }

            $progress->latestDeltaToken = $deltaResponse->nextToken;
            $this->syncCheckpointLifecycleService->advance(
                provider: 'microsoft_graph',
                checkpointKey: $checkpointKey,
                calendarAccountId: $calendarAccountId,
                checkpointToken: $progress->latestDeltaToken,
                metadata: [
                    'mode' => $mode,
                    'sync_job_id' => $syncJobId,
                    'partial' => true,
                    'pages_processed' => $progress->pageCount,
                    'delta_items_seen' => $progress->deltaItemCount,
                    'hydration_gets' => $progress->hydrationGetCount,
                ],
            );

            $request = new GraphDeltaEventsRequest(
                userId: $userId,
                calendarId: $account->providerCalendarId,
                sourceSystem: $sourceSystem,
                checkpointToken: $deltaResponse->nextToken,
                top: $top,
            );
        } while (true);
    }
}
