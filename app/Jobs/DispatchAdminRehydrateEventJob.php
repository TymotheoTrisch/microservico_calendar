<?php

namespace App\Jobs;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\Services\GraphIncompleteEventRehydrationService;
use App\Application\Services\SyncJobFailureRecorderService;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DispatchAdminRehydrateEventJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly string $eventId,
        public readonly string $syncJobId,
    ) {
        $this->onQueue('sync');
    }

    public function handle(
        SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        GraphIncompleteEventRehydrationService $rehydrationService,
        SyncJobFailureRecorderService $failureRecorder,
    ): void {
        $event = CalendarEventModel::withTrashed()->find($this->eventId);

        if (! $event instanceof CalendarEventModel) {
            $syncJobWriteRepository->markFailed($this->syncJobId, 'ADMIN_EVENT_NOT_FOUND', 'Event was not found for admin rehydration.');

            return;
        }

        $calendarAccountId = (string) $event->getAttribute('calendar_account_id');

        try {
            $syncJobWriteRepository->markProcessing($this->syncJobId);
            $result = $rehydrationService->rehydrate(
                calendarAccountId: $calendarAccountId,
                ownerEmail: null,
                from: optional($event->getAttribute('starts_at'))->toIso8601String(),
                to: optional($event->getAttribute('ends_at'))->toIso8601String(),
                apply: true,
                limit: 1,
            );

            if ($result->failed > 0) {
                $syncJobWriteRepository->markFailed(
                    $this->syncJobId,
                    'ADMIN_REHYDRATE_FAILED',
                    (string) ($result->failures[0]['error'] ?? 'Admin event rehydration failed.'),
                );

                return;
            }

            $syncJobWriteRepository->markCompleted($this->syncJobId, $result->changed);
        } catch (Throwable $throwable) {
            $failureRecorder->record(
                syncJobId: $this->syncJobId,
                calendarAccountId: $calendarAccountId,
                sourceSystem: (string) ($event->getAttribute('source_system') ?: 'calendar_global'),
                operationType: 'admin_event_rehydrate',
                throwable: $throwable,
            );
        }
    }
}
