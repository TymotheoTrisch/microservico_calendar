<?php

namespace App\Application\Services;

use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Support\Collection;

class EventPublicationResolver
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

        $sourceSystemByEventId = [];

        foreach ($events as $event) {
            $sourceSystemByEventId[$event->id] = $event->sourceSystem;
        }

        $publicationByEventId = $this->resolveForEventIds(
            array_values(array_unique(array_map(
                static fn (CanonicalCalendarEvent $event): string => $event->id,
                $events,
            ))),
            $provider,
            $sourceSystemByEventId,
        );

        return array_map(
            fn (CanonicalCalendarEvent $event): CanonicalCalendarEvent => $this->withPublication(
                $event,
                $publicationByEventId[$event->id] ?? null,
            ),
            $events,
        );
    }

    public function attachToCanonicalEvent(CanonicalCalendarEvent $event, string $provider = 'microsoft_graph'): CanonicalCalendarEvent
    {
        $publication = $this->resolveForEventIds([$event->id], $provider, [
            $event->id => $event->sourceSystem,
        ]);

        return $this->withPublication($event, $publication[$event->id] ?? null);
    }

    /**
     * @param  array<int, string>  $eventIds
     * @param  array<string, string>|null  $sourceSystemByEventId
     * @return array<string, array<string, mixed>>
     */
    public function resolveForEventIds(
        array $eventIds,
        string $provider = 'microsoft_graph',
        ?array $sourceSystemByEventId = null,
    ): array {
        $links = $this->eventLinkRepository->findByEventIdsAndProvider($eventIds, $provider);
        $publicationByEventId = [];

        foreach ($links as $link) {
            $publicationByEventId[$link->calendarEventId] = [
                'provider' => $link->provider,
                'status' => $link->linkStatus,
                'provider_event_id' => $link->providerEventId,
                'last_synced_at' => $link->lastSyncedAt?->format(DateTimeInterface::ATOM),
            ];
        }

        $eventIdsWithoutLinks = array_values(array_filter(
            $eventIds,
            fn (string $eventId): bool => ! array_key_exists($eventId, $publicationByEventId)
                && ($sourceSystemByEventId[$eventId] ?? 'calendar_global') === 'calendar_global',
        ));

        if ($eventIdsWithoutLinks !== []) {
            $publicationByEventId += $this->resolveFromLatestGraphJobs($eventIdsWithoutLinks, $provider);
        }

        return $publicationByEventId;
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, array<string, mixed>>
     */
    private function resolveFromLatestGraphJobs(array $eventIds, string $provider): array
    {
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
            ->latest('created_at')
            ->get();

        if ($jobs->isEmpty()) {
            return [];
        }

        $latestJobByEventId = [];

        foreach ($jobs as $job) {
            $eventId = $this->eventIdFromJobPayload($job);

            if ($eventId === null || isset($latestJobByEventId[$eventId])) {
                continue;
            }

            $latestJobByEventId[$eventId] = $job;
        }

        if ($latestJobByEventId === []) {
            return [];
        }

        $latestErrorByEventId = $this->latestIntegrationErrorsByEventId(array_keys($latestJobByEventId));
        $publicationByEventId = [];

        foreach ($latestJobByEventId as $eventId => $job) {
            $error = $latestErrorByEventId[$eventId] ?? null;
            $retryable = $error !== null
                ? (bool) $error->getAttribute('retryable')
                : false;

            $publication = [
                'provider' => $provider,
                'status' => $this->publicationStatusFromJob($job, $retryable),
                'provider_event_id' => null,
                'last_synced_at' => null,
                'last_attempted_at' => $this->lastAttemptedAt($job),
                'job_id' => (string) $job->getAttribute('id'),
                'job_type' => (string) $job->getAttribute('job_type'),
            ];

            if ((string) $job->getAttribute('status') === 'failed') {
                $publication['error_code'] = (string) ($job->getAttribute('error_code') ?? $error?->getAttribute('error_code') ?? 'GRAPH_PUBLICATION_FAILED');
                $publication['error_message'] = $this->sanitizeErrorMessage(
                    $job->getAttribute('error_message') ?? $error?->getAttribute('error_message'),
                );
                $publication['retryable'] = $retryable;
            }

            $publicationByEventId[$eventId] = $publication;
        }

        return $publicationByEventId;
    }

    /**
     * @param  array<int, string>  $eventIds
     * @return array<string, IntegrationErrorModel>
     */
    private function latestIntegrationErrorsByEventId(array $eventIds): array
    {
        /** @var Collection<int, IntegrationErrorModel> $errors */
        $errors = IntegrationErrorModel::query()
            ->where('provider', 'microsoft_graph')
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

    private function eventIdFromJobPayload(SyncJobModel $job): ?string
    {
        $payload = $job->getAttribute('payload');

        if (! is_array($payload)) {
            return null;
        }

        $eventId = $payload['event_id'] ?? $payload['calendar_event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function publicationStatusFromJob(SyncJobModel $job, bool $retryable): string
    {
        return match ((string) $job->getAttribute('status')) {
            'pending' => 'pending',
            'processing' => 'processing',
            'failed' => $retryable ? 'retrying' : 'failed',
            'completed' => 'not_applicable',
            default => 'not_applicable',
        };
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

    private function sanitizeErrorMessage(mixed $message): string
    {
        if (! is_string($message)) {
            return 'Graph publication failed.';
        }

        return $this->sensitiveDataSanitizer->sanitizeMessage($message) ?? 'Graph publication failed.';
    }

    /**
     * @param  array<string, mixed>|null  $publication
     */
    private function withPublication(CanonicalCalendarEvent $event, ?array $publication): CanonicalCalendarEvent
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
            publication: $publication,
            createdAt: $event->createdAt,
            updatedAt: $event->updatedAt,
            deletedAt: $event->deletedAt,
            publicationDiagnostics: $event->publicationDiagnostics,
        );
    }
}
