<?php

namespace App\Jobs;

use App\Application\Services\CalendarAccountGraphSyncExecutionService;
use App\Application\Services\SyncJobFailureRecorderService;
use App\Integrations\MicrosoftGraph\Exceptions\GraphIntegrationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DispatchIncrementalSyncForCalendarAccountJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(
        public readonly string $calendarAccountId,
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
        return [5, 10, 20, 40];
    }

    public function handle(
        CalendarAccountGraphSyncExecutionService $executionService,
        SyncJobFailureRecorderService $failureRecorderService,
    ): void {
        try {
            $executionService->executeIncremental(
                calendarAccountId: $this->calendarAccountId,
                syncJobId: $this->syncJobId,
                sourceSystem: $this->sourceSystem,
            );
        } catch (GraphIntegrationException $exception) {
            if ($exception->isRetryable()) {
                throw $exception;
            }

            $failureRecorderService->record(
                syncJobId: $this->syncJobId,
                calendarAccountId: $this->calendarAccountId,
                sourceSystem: $this->sourceSystem,
                operationType: 'sync_incremental_account',
                throwable: $exception,
            );
        }
    }

    public function failed(Throwable $exception): void
    {
        app(SyncJobFailureRecorderService::class)->record(
            syncJobId: $this->syncJobId,
            calendarAccountId: $this->calendarAccountId,
            sourceSystem: $this->sourceSystem,
            operationType: 'sync_incremental_account',
            throwable: $exception,
        );
    }
}
