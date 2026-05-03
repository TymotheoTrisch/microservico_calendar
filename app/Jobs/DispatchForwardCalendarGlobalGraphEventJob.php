<?php

namespace App\Jobs;

use App\Application\Services\CalendarGlobalGraphSyncOperationService;
use App\Application\Services\GraphEventSyncFailureService;
use App\Integrations\MicrosoftGraph\Exceptions\GraphIntegrationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DispatchForwardCalendarGlobalGraphEventJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(
        public readonly string $eventId,
        public readonly string $syncJobId,
        public readonly string $sourceSystem,
    ) {
        $this->onQueue('sync');
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        $baseSeconds = max(1, (int) ceil(((int) config('services.microsoft_graph.retry_base_ms', 250)) / 1000));

        return [$baseSeconds, $baseSeconds * 2, $baseSeconds * 4, $baseSeconds * 8];
    }

    public function handle(
        CalendarGlobalGraphSyncOperationService $operationService,
        GraphEventSyncFailureService $failureService,
    ): void {
        try {
            $operationService->executeForward($this->eventId, $this->syncJobId, $this->sourceSystem);
        } catch (GraphIntegrationException $exception) {
            if ($exception->isRetryable()) {
                throw $exception;
            }

            $failureService->recordFailure(
                syncJobId: $this->syncJobId,
                eventId: $this->eventId,
                sourceSystem: $this->sourceSystem,
                operationType: 'graph_calendar_global_forward',
                throwable: $exception,
            );
        }
    }

    public function failed(Throwable $exception): void
    {
        app(GraphEventSyncFailureService::class)->recordFailure(
            syncJobId: $this->syncJobId,
            eventId: $this->eventId,
            sourceSystem: $this->sourceSystem,
            operationType: 'graph_calendar_global_forward',
            throwable: $exception,
        );
    }
}
