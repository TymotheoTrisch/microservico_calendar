<?php

namespace App\Jobs;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\Services\BlackoutPeriodGraphSyncOperationService;
use App\Application\Services\CalendarAccountGraphSyncExecutionService;
use App\Application\Services\CalendarGlobalGraphSyncOperationService;
use App\Application\Services\HomeOfficeGraphSyncOperationService;
use App\Application\Services\SyncJobFailureRecorderService;
use App\Support\Enums\SyncJobType;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DispatchReprocessSyncJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly string $targetSyncJobId,
        public readonly string $newSyncJobId,
        public readonly string $sourceSystem,
    ) {
        $this->onQueue('sync');
    }

    public function handle(
        SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        CalendarAccountGraphSyncExecutionService $executionService,
        HomeOfficeGraphSyncOperationService $homeOfficeGraphSyncOperationService,
        BlackoutPeriodGraphSyncOperationService $blackoutPeriodGraphSyncOperationService,
        CalendarGlobalGraphSyncOperationService $calendarGlobalGraphSyncOperationService,
        SyncJobFailureRecorderService $failureRecorderService,
    ): void {
        $targetSyncJob = $syncJobWriteRepository->findById($this->targetSyncJobId);
        $newSyncJob = $syncJobWriteRepository->findById($this->newSyncJobId);

        if ($targetSyncJob === null || $newSyncJob === null) {
            return;
        }

        $calendarAccountId = $targetSyncJob->calendarAccountId ?? ($targetSyncJob->payload['calendar_account_id'] ?? null);

        if ($calendarAccountId === null) {
            $syncJobWriteRepository->markFailed($this->newSyncJobId, 'REPROCESS_INVALID_PAYLOAD', 'Cannot determine calendar account for reprocess.');

            return;
        }

        try {
            if ($targetSyncJob->jobType === SyncJobType::SYNC_FULL_ACCOUNT->value) {
                $executionService->executeFull($calendarAccountId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value) {
                $executionService->executeIncremental($calendarAccountId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === SyncJobType::SYNC_RANGE_ACCOUNT->value) {
                $startsAt = $targetSyncJob->payload['starts_at'] ?? null;
                $endsAt = $targetSyncJob->payload['ends_at'] ?? null;

                if (! is_string($startsAt) || trim($startsAt) === '' || ! is_string($endsAt) || trim($endsAt) === '') {
                    $syncJobWriteRepository->markFailed(
                        $this->newSyncJobId,
                        'REPROCESS_INVALID_PAYLOAD',
                        'Cannot determine range for reprocess.',
                    );

                    return;
                }

                $executionService->executeRange($calendarAccountId, $this->newSyncJobId, $this->sourceSystem, $startsAt, $endsAt);

                return;
            }

            $eventId = $targetSyncJob->payload['event_id'] ?? null;

            if (! is_string($eventId) || trim($eventId) === '') {
                $syncJobWriteRepository->markFailed(
                    $this->newSyncJobId,
                    'REPROCESS_INVALID_PAYLOAD',
                    'Cannot determine event for reprocess.',
                );

                return;
            }

            if ($targetSyncJob->jobType === 'graph_home_office_create') {
                $homeOfficeGraphSyncOperationService->executeCreate($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_home_office_update') {
                $homeOfficeGraphSyncOperationService->executeUpdate($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_home_office_delete') {
                $homeOfficeGraphSyncOperationService->executeDelete($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_blackout_period_create') {
                $blackoutPeriodGraphSyncOperationService->executeCreate($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_blackout_period_update') {
                $blackoutPeriodGraphSyncOperationService->executeUpdate($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_blackout_period_delete') {
                $blackoutPeriodGraphSyncOperationService->executeDelete($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_calendar_global_create') {
                $calendarGlobalGraphSyncOperationService->executeCreate($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_calendar_global_update') {
                $calendarGlobalGraphSyncOperationService->executeUpdate($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_calendar_global_delete') {
                $calendarGlobalGraphSyncOperationService->executeDelete($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_calendar_global_respond') {
                $calendarGlobalGraphSyncOperationService->executeRespond($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_calendar_global_cancel') {
                $calendarGlobalGraphSyncOperationService->executeCancel($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            if ($targetSyncJob->jobType === 'graph_calendar_global_forward') {
                $calendarGlobalGraphSyncOperationService->executeForward($eventId, $this->newSyncJobId, $this->sourceSystem);

                return;
            }

            $syncJobWriteRepository->markFailed(
                $this->newSyncJobId,
                'REPROCESS_UNSUPPORTED_JOB_TYPE',
                "Reprocess is not supported for job type {$targetSyncJob->jobType}.",
            );
        } catch (Throwable $throwable) {
            $failureRecorderService->record(
                syncJobId: $this->newSyncJobId,
                calendarAccountId: $calendarAccountId,
                sourceSystem: $this->sourceSystem,
                operationType: 'sync_reprocess_'.$targetSyncJob->jobType,
                throwable: $throwable,
            );
        }
    }

    public function failed(Throwable $throwable): void
    {
        $syncJobWriteRepository = app(SyncJobWriteRepositoryInterface::class);
        $targetSyncJob = $syncJobWriteRepository->findById($this->targetSyncJobId);
        $calendarAccountId = $targetSyncJob?->calendarAccountId ?? ($targetSyncJob?->payload['calendar_account_id'] ?? 'unknown');

        app(SyncJobFailureRecorderService::class)->record(
            syncJobId: $this->newSyncJobId,
            calendarAccountId: (string) $calendarAccountId,
            sourceSystem: $this->sourceSystem,
            operationType: 'sync_reprocess',
            throwable: $throwable,
        );
    }
}
