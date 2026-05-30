<?php

namespace App\Application\Admin\Actions;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\Services\AuditTrailService;
use App\Application\Services\SyncAdministrationService;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Jobs\DispatchAdminRehydrateEventJob;
use App\Support\Exceptions\CalendarEventNotFoundException;

final class AdminOperationalActionService
{
    public function __construct(
        private readonly SyncAdministrationService $syncAdministration,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly AuditTrailService $auditTrail,
        private readonly AdminCalendarAccessService $calendarAccess,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function reprocessEvent(string $eventId): array
    {
        $event = CalendarEventModel::withTrashed()->find($eventId);

        if (! $event instanceof CalendarEventModel || ! $this->calendarAccess->canWriteEvent($eventId)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $job = SyncJobModel::query()
            ->where('status', 'failed')
            ->where(function ($query) use ($eventId): void {
                $query->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();

        if (! $job instanceof SyncJobModel) {
            throw new \InvalidArgumentException('No failed job was found for this event.');
        }

        $accepted = $this->syncAdministration->requestReprocess(
            syncJobId: (string) $job->getAttribute('id'),
            sourceSystem: (string) ($job->getAttribute('source_system') ?: $event->getAttribute('source_system') ?: 'calendar_global'),
        );

        $this->auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'admin_event_reprocess_request',
            entityType: 'calendar_event',
            entityId: $eventId,
            status: 'pending',
            provider: 'microsoft_graph',
            metadata: array_merge($this->adminMetadata(), [
                'target_sync_job_id' => $job->getAttribute('id'),
                'new_sync_job_id' => $accepted->syncJobId,
                'owner_email' => $event->getAttribute('owner_email'),
                'calendar_account_id' => $event->getAttribute('calendar_account_id'),
            ]),
        );

        return [
            'operation' => 'admin_event_reprocess',
            'event_id' => $eventId,
            'sync_job_id' => $accepted->syncJobId,
            'status' => $accepted->status,
            'next_step' => 'Acompanhe o novo job em Jobs e atualize a telemetry do evento.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rehydrateEvent(string $eventId): array
    {
        $event = CalendarEventModel::withTrashed()->find($eventId);

        if (! $event instanceof CalendarEventModel || ! $this->calendarAccess->canWriteEvent($eventId)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $calendarAccountId = (string) $event->getAttribute('calendar_account_id');
        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'admin_event_rehydrate',
            sourceSystem: (string) ($event->getAttribute('source_system') ?: 'calendar_global'),
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $eventId,
                'calendar_account_id' => $calendarAccountId,
                'starts_at' => optional($event->getAttribute('starts_at'))->toIso8601String(),
                'ends_at' => optional($event->getAttribute('ends_at'))->toIso8601String(),
            ],
            calendarAccountId: $calendarAccountId,
        );

        DispatchAdminRehydrateEventJob::dispatch($eventId, $syncJob->id)->onQueue('sync');
        $this->auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'admin_event_rehydrate_request',
            entityType: 'calendar_event',
            entityId: $eventId,
            status: 'pending',
            provider: 'microsoft_graph',
            metadata: array_merge($this->adminMetadata(), [
                'sync_job_id' => $syncJob->id,
                'owner_email' => $event->getAttribute('owner_email'),
                'calendar_account_id' => $calendarAccountId,
            ]),
        );

        return [
            'operation' => 'admin_event_rehydrate',
            'event_id' => $eventId,
            'sync_job_id' => $syncJob->id,
            'status' => 'pending',
            'next_step' => 'Aguarde o worker executar a reidratacao e recarregue a telemetry.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function unsafeRepairPublicationResponse(string $eventId): array
    {
        if (! CalendarEventModel::withTrashed()->where('id', $eventId)->exists() || ! $this->calendarAccess->canWriteEvent($eventId)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        $this->auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'admin_event_repair_publication_blocked',
            entityType: 'calendar_event',
            entityId: $eventId,
            status: 'blocked',
            provider: 'microsoft_graph',
            errorCode: 'ADMIN_REPAIR_PUBLICATION_UNSAFE',
            errorMessage: 'Publication repair is not automated because it could recreate or overwrite Graph state unsafely.',
            metadata: $this->adminMetadata(),
        );

        return [
            'operation' => 'admin_event_repair_publication',
            'event_id' => $eventId,
            'status' => 'blocked',
            'error_code' => 'ADMIN_REPAIR_PUBLICATION_UNSAFE',
            'next_step' => 'Use telemetry para identificar o link/job ausente e execute reparo manual controlado. Recriacao cega no Graph permanece bloqueada.',
        ];
    }

    public function accountById(string $accountId): CalendarAccountModel
    {
        $account = CalendarAccountModel::query()->find($accountId);

        if (! $account instanceof CalendarAccountModel || ! $this->calendarAccess->canWriteAccount($accountId)) {
            throw new \InvalidArgumentException('Calendar account not found.');
        }

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    private function adminMetadata(): array
    {
        $request = request();
        $actor = $request?->attributes->get('admin_actor');

        return [
            'admin_user_id' => is_object($actor) && property_exists($actor, 'id') ? $actor->id : null,
            'admin_email' => is_object($actor) && property_exists($actor, 'email') ? $actor->email : null,
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ];
    }
}
