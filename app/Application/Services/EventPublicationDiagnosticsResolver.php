<?php

namespace App\Application\Services;

use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Domain\CalendarEvent\Entities\EventLink;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Support\Collection;

class EventPublicationDiagnosticsResolver
{
    /**
     * @var array<int, string>
     */
    private array $calendarGlobalGraphJobTypes = [
        'graph_calendar_global_create',
        'graph_calendar_global_update',
        'graph_calendar_global_delete',
        'graph_calendar_global_respond',
        'graph_calendar_global_cancel',
        'graph_calendar_global_forward',
    ];

    public function __construct(
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    /**
     * @param  array<int, CanonicalCalendarEvent>  $events
     * @return array<int, CanonicalCalendarEvent>
     */
    public function attachToCanonicalEvents(array $events, string $provider = 'microsoft_graph'): array
    {
        if ($events === []) {
            return [];
        }

        $eventIds = array_values(array_unique(array_map(
            static fn (CanonicalCalendarEvent $event): string => $event->id,
            $events,
        )));
        $diagnosticsByEventId = $this->resolveForEventIds($eventIds, $provider);

        return array_map(
            function (CanonicalCalendarEvent $event) use ($diagnosticsByEventId): CanonicalCalendarEvent {
                $diagnostics = $diagnosticsByEventId[$event->id] ?? $this->notApplicableDiagnostics($event);

                if ($event->sourceSystem !== 'calendar_global'
                    && ($diagnostics['state'] ?? null) === 'not_applicable'
                    && (int) ($diagnostics['sync_history_count'] ?? 0) === 0
                    && ($diagnostics['graph_link_status'] ?? null) === 'missing') {
                    $diagnostics = $this->notApplicableDiagnostics($event);
                }

                return $this->withDiagnostics($event, $diagnostics);
            },
            $events,
        );
    }

    public function attachToCanonicalEvent(CanonicalCalendarEvent $event, string $provider = 'microsoft_graph'): CanonicalCalendarEvent
    {
        $diagnostics = $this->resolveForEventIds([$event->id], $provider);

        return $this->withDiagnostics($event, $diagnostics[$event->id] ?? $this->notApplicableDiagnostics($event));
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, array<string, mixed>>
     */
    public function resolveForEventIds(array $eventIds, string $provider = 'microsoft_graph'): array
    {
        $linksByEventId = $this->linksByEventId($eventIds, $provider);
        $jobsByEventId = $this->jobsByEventId($eventIds, $provider);
        $latestErrorByEventId = $this->latestIntegrationErrorsByEventId($eventIds, $provider);
        $diagnostics = [];

        foreach ($eventIds as $eventId) {
            $link = $linksByEventId[$eventId] ?? null;
            $jobs = $jobsByEventId[$eventId] ?? [];
            $lastJob = $jobs[0] ?? null;
            $lastError = $latestErrorByEventId[$eventId] ?? null;

            $diagnostics[$eventId] = $this->diagnosticsForEvent($link, $jobs, $lastJob, $lastError, $provider);
        }

        return $diagnostics;
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, EventLink>
     */
    private function linksByEventId(array $eventIds, string $provider): array
    {
        $links = $this->eventLinkRepository->findByEventIdsAndProvider($eventIds, $provider);
        $byEventId = [];

        foreach ($links as $link) {
            $byEventId[$link->calendarEventId] = $link;
        }

        return $byEventId;
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, array<int, SyncJobModel>>
     */
    private function jobsByEventId(array $eventIds, string $provider): array
    {
        if ($eventIds === []) {
            return [];
        }

        /** @var Collection<int, SyncJobModel> $jobs */
        $jobs = SyncJobModel::query()
            ->where('provider', $provider)
            ->whereIn('job_type', $this->calendarGlobalGraphJobTypes)
            ->where(function ($query) use ($eventIds): void {
                foreach ($eventIds as $eventId) {
                    $query
                        ->orWhere('payload->event_id', $eventId)
                        ->orWhere('payload->calendar_event_id', $eventId);
                }
            })
            ->orderByDesc('created_at')
            ->get();

        $byEventId = [];

        foreach ($jobs as $job) {
            $eventId = $this->eventIdFromJobPayload($job);

            if ($eventId === null) {
                continue;
            }

            $byEventId[$eventId][] = $job;
        }

        return $byEventId;
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, IntegrationErrorModel>
     */
    private function latestIntegrationErrorsByEventId(array $eventIds, string $provider): array
    {
        if ($eventIds === []) {
            return [];
        }

        /** @var Collection<int, IntegrationErrorModel> $errors */
        $errors = IntegrationErrorModel::query()
            ->where('provider', $provider)
            ->where('entity_type', 'calendar_event')
            ->whereIn('entity_id', $eventIds)
            ->whereIn('operation_type', $this->calendarGlobalGraphJobTypes)
            ->latest('occurred_at')
            ->get();

        $latestByEventId = [];

        foreach ($errors as $error) {
            $eventId = (string) $error->getAttribute('entity_id');

            if ($eventId !== '' && ! isset($latestByEventId[$eventId])) {
                $latestByEventId[$eventId] = $error;
            }
        }

        return $latestByEventId;
    }

    /**
     * @param  array<int, SyncJobModel>  $jobs
     * @return array<string, mixed>
     */
    private function diagnosticsForEvent(
        ?EventLink $link,
        array $jobs,
        ?SyncJobModel $lastJob,
        ?IntegrationErrorModel $lastError,
        string $provider,
    ): array {
        $graphLinkStatus = $link?->linkStatus ?? 'missing';
        $flags = [];
        $state = 'not_applicable';
        $retryable = null;

        if ($link !== null && in_array($link->linkStatus, ['linked', 'updated'], true)) {
            $state = $link->linkStatus;
        } elseif ($link !== null && $link->linkStatus === 'deleted') {
            $state = 'deleted';
        } elseif ($lastJob !== null) {
            $retryable = $this->retryable($lastJob, $lastError);
            $state = $this->stateFromJob($lastJob, $retryable);

            if ((string) $lastJob->getAttribute('status') === 'completed') {
                $flags[] = 'completed_job_without_graph_link';
            }
        } else {
            $flags[] = 'orphan';
            $flags[] = 'missing_graph_link';
            $flags[] = 'missing_graph_job';
        }

        if ($link === null && $lastJob !== null) {
            $flags[] = 'missing_graph_link';
        }

        $errorCode = $this->errorCode($lastJob, $lastError);
        $errorMessage = $this->errorMessage($lastJob, $lastError);
        $operationState = $lastJob !== null ? $this->operationStateFromJob($lastJob, $this->retryable($lastJob, $lastError)) : null;
        $operationFlags = $this->operationFlags($operationState);

        return [
            'state' => $state,
            'graph_link_status' => $graphLinkStatus,
            'provider_event_id' => $link?->providerEventId,
            'last_job_id' => $lastJob !== null ? (string) $lastJob->getAttribute('id') : null,
            'last_job_type' => $lastJob !== null ? (string) $lastJob->getAttribute('job_type') : null,
            'last_job_status' => $lastJob !== null ? (string) $lastJob->getAttribute('status') : null,
            'last_attempted_at' => $lastJob !== null ? $this->lastAttemptedAt($lastJob) : null,
            'last_success_at' => $this->lastSuccessAt($link, $jobs),
            'retry_count' => $this->retryCount($jobs),
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'retryable' => $retryable,
            'sync_history_count' => count($jobs),
            'operation_state' => $operationState,
            'operation_type' => $lastJob !== null ? (string) $lastJob->getAttribute('job_type') : null,
            'operation_job_id' => $lastJob !== null ? (string) $lastJob->getAttribute('id') : null,
            'operation_job_status' => $lastJob !== null ? (string) $lastJob->getAttribute('status') : null,
            'operation_last_attempted_at' => $lastJob !== null ? $this->lastAttemptedAt($lastJob) : null,
            'operation_error_code' => $operationState !== null ? $errorCode : null,
            'operation_error_message' => $operationState !== null ? $errorMessage : null,
            'operation_retryable' => $operationState !== null ? $this->retryable($lastJob, $lastError) : null,
            'flags' => array_values(array_unique([...$flags, ...$operationFlags])),
            'provider' => $provider,
        ];
    }

    private function stateFromJob(SyncJobModel $job, bool $retryable): string
    {
        return match ((string) $job->getAttribute('status')) {
            'pending' => 'pending',
            'processing' => 'processing',
            'failed' => $retryable ? 'retrying' : 'failed',
            'completed' => 'inconsistent',
            default => 'not_applicable',
        };
    }

    private function operationStateFromJob(SyncJobModel $job, bool $retryable): ?string
    {
        return match ((string) $job->getAttribute('status')) {
            'pending' => 'pending',
            'processing' => 'processing',
            'failed' => $retryable ? 'retrying' : 'failed',
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function operationFlags(?string $operationState): array
    {
        return match ($operationState) {
            'pending' => ['pending_operation'],
            'processing' => ['processing_operation'],
            'failed' => ['failed_operation'],
            'retrying' => ['retrying_operation'],
            default => [],
        };
    }

    private function retryable(SyncJobModel $job, ?IntegrationErrorModel $error): bool
    {
        if ($error !== null) {
            return (bool) $error->getAttribute('retryable');
        }

        $errorCode = (string) ($job->getAttribute('error_code') ?? '');

        return str_contains($errorCode, 'RATE_LIMIT')
            || str_contains($errorCode, 'TRANSIENT')
            || str_contains($errorCode, 'TIMEOUT');
    }

    /**
     * @param  array<int, SyncJobModel>  $jobs
     */
    private function lastSuccessAt(?EventLink $link, array $jobs): ?string
    {
        if ($link?->lastSyncedAt !== null) {
            return $link->lastSyncedAt->format(DateTimeInterface::ATOM);
        }

        foreach ($jobs as $job) {
            if ((string) $job->getAttribute('status') !== 'completed') {
                continue;
            }

            $finishedAt = $job->getAttribute('finished_at') ?? $job->getAttribute('updated_at');

            if ($finishedAt instanceof DateTimeInterface) {
                return $finishedAt->format(DateTimeInterface::ATOM);
            }
        }

        return null;
    }

    /**
     * @param  array<int, SyncJobModel>  $jobs
     */
    private function retryCount(array $jobs): int
    {
        return count(array_filter(
            $jobs,
            static fn (SyncJobModel $job): bool => (string) $job->getAttribute('status') === 'failed',
        ));
    }

    private function errorCode(?SyncJobModel $job, ?IntegrationErrorModel $error): ?string
    {
        if ($job !== null && $job->getAttribute('error_code') !== null) {
            return (string) $job->getAttribute('error_code');
        }

        return $error !== null ? (string) $error->getAttribute('error_code') : null;
    }

    private function errorMessage(?SyncJobModel $job, ?IntegrationErrorModel $error): ?string
    {
        $message = $job?->getAttribute('error_message') ?? $error?->getAttribute('error_message');

        if (! is_string($message) || trim($message) === '') {
            return null;
        }

        return $this->sensitiveDataSanitizer->sanitizeMessage($message);
    }

    private function lastAttemptedAt(SyncJobModel $job): ?string
    {
        foreach (['finished_at', 'started_at', 'updated_at', 'created_at'] as $attribute) {
            $value = $job->getAttribute($attribute);

            if ($value instanceof DateTimeInterface) {
                return $value->format(DateTimeInterface::ATOM);
            }
        }

        return null;
    }

    private function eventIdFromJobPayload(SyncJobModel $job): ?string
    {
        $payload = $job->getAttribute('payload');

        if (! is_array($payload)) {
            return null;
        }

        $eventId = $payload['event_id'] ?? $payload['calendar_event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function notApplicableDiagnostics(CanonicalCalendarEvent $event): array
    {
        $flags = [];

        if ($event->sourceSystem === 'calendar_global') {
            $flags = ['orphan', 'missing_graph_link', 'missing_graph_job'];
        }

        return [
            'state' => 'not_applicable',
            'graph_link_status' => $event->sourceSystem === 'calendar_global' ? 'missing' : null,
            'provider_event_id' => null,
            'last_job_id' => null,
            'last_job_type' => null,
            'last_job_status' => null,
            'last_attempted_at' => null,
            'last_success_at' => null,
            'retry_count' => 0,
            'error_code' => null,
            'error_message' => null,
            'retryable' => null,
            'sync_history_count' => 0,
            'operation_state' => null,
            'operation_type' => null,
            'operation_job_id' => null,
            'operation_job_status' => null,
            'operation_last_attempted_at' => null,
            'operation_error_code' => null,
            'operation_error_message' => null,
            'operation_retryable' => null,
            'flags' => $flags,
            'provider' => 'microsoft_graph',
        ];
    }

    /**
     * @param  array<string, mixed>  $diagnostics
     */
    private function withDiagnostics(CanonicalCalendarEvent $event, array $diagnostics): CanonicalCalendarEvent
    {
        return new CanonicalCalendarEvent(
            id: $event->id,
            calendarAccountId: $event->calendarAccountId,
            ownerEmail: $event->ownerEmail,
            teamCode: $event->teamCode,
            teamName: $event->teamName,
            sectorCode: $event->sectorCode,
            sectorName: $event->sectorName,
            leaderEmail: $event->leaderEmail,
            organizationResolutionStatus: $event->organizationResolutionStatus,
            eventType: $event->eventType,
            authority: $event->authority,
            sourceSystem: $event->sourceSystem,
            title: $event->title,
            description: $event->description,
            startsAt: $event->startsAt,
            endsAt: $event->endsAt,
            timezone: $event->timezone,
            isAllDay: $event->isAllDay,
            status: $event->status,
            idempotencyKey: $event->idempotencyKey,
            externalReference: $event->externalReference,
            metadata: $event->metadata,
            descriptionFormat: $event->descriptionFormat,
            responseRequested: $event->responseRequested,
            allowNewTimeProposals: $event->allowNewTimeProposals,
            hideAttendees: $event->hideAttendees,
            importance: $event->importance,
            sensitivity: $event->sensitivity,
            showAs: $event->showAs,
            location: $event->location,
            locations: $event->locations,
            attendees: $event->attendees,
            isOnlineMeeting: $event->isOnlineMeeting,
            onlineMeetingProvider: $event->onlineMeetingProvider,
            onlineMeeting: $event->onlineMeeting,
            recurrence: $event->recurrence,
            responseStatus: $event->responseStatus,
            organizer: $event->organizer,
            isOrganizer: $event->isOrganizer,
            publication: $event->publication,
            createdAt: $event->createdAt,
            updatedAt: $event->updatedAt,
            deletedAt: $event->deletedAt,
            publicationDiagnostics: $diagnostics,
        );
    }
}
