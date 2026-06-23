<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\SyncJobRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\Shared\Entities\SyncJob;
use App\Jobs\DispatchCreateCalendarGlobalGraphEventJob;
use App\Jobs\DispatchDeleteCalendarGlobalGraphEventJob;
use App\Jobs\DispatchUpdateCalendarGlobalGraphEventJob;
use App\Support\Enums\SyncJobType;
use App\Support\Utils\CalendarEventGraphMetadata;
use Illuminate\Validation\ValidationException;

class CalendarEventGraphPublicationScheduler
{
    private const PROFILE_NONE = 'none';
    private const PROFILE_GRAPH_EVENT = 'calendar_event';

    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SyncJobRepositoryInterface $syncJobRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
    ) {
    }

    public function scheduleForCreatedEvent(CalendarEvent $event): ?SyncJob
    {
        return match ($this->publicationProfile($event)) {
            self::PROFILE_GRAPH_EVENT => $this->scheduleGraphEventCreate($event),
            default => null,
        };
    }

    public function scheduleForUpdatedEvent(CalendarEvent $previousEvent, CalendarEvent $updatedEvent): ?SyncJob
    {
        $previousProfile = $this->publicationProfile($previousEvent);
        $updatedProfile = $this->publicationProfile($updatedEvent);

        if ($previousProfile === self::PROFILE_NONE && $updatedProfile === self::PROFILE_NONE) {
            return null;
        }

        if ($previousProfile !== self::PROFILE_NONE && $updatedProfile === self::PROFILE_NONE) {
            return $this->scheduleDeleteByProfile($previousEvent, $previousProfile);
        }

        if ($previousProfile === self::PROFILE_NONE) {
            return $this->scheduleForCreatedEvent($updatedEvent);
        }

        if ($previousProfile !== $updatedProfile) {
            $this->scheduleDeleteByProfile($previousEvent, $previousProfile);

            return $this->scheduleForCreatedEvent($updatedEvent);
        }

        return match ($updatedProfile) {
            self::PROFILE_GRAPH_EVENT => $this->scheduleGraphEventUpdate($updatedEvent),
            default => null,
        };
    }

    public function scheduleForDeletedEvent(CalendarEvent $event): ?SyncJob
    {
        if ($this->usesGraphEventPublication($event) && ! $this->hasActiveGraphLink($event)) {
            return null;
        }

        return $this->scheduleDeleteByProfile($event, $this->publicationProfile($event));
    }

    public function usesGraphEventPublication(CalendarEvent $event): bool
    {
        return $this->publicationProfileForEvent($event) === self::PROFILE_GRAPH_EVENT;
    }

    public function requiresGraphPublication(CalendarEvent $event): bool
    {
        return $this->publicationProfileForEvent($event) !== self::PROFILE_NONE;
    }

    public function metadataRequestsGraphPublication(?array $metadata): bool
    {
        $profile = CalendarEventGraphMetadata::string($metadata, 'graph_publication_profile');

        if ($profile === null) {
            return false;
        }

        return $this->normalizePublicationProfile($profile) !== self::PROFILE_NONE;
    }

    public function scheduleGraphLinkedDelete(CalendarEvent $event): ?SyncJob
    {
        $this->assertCalendarAccount($event, 'linked Microsoft Graph events');

        return $this->scheduleGraphEventDelete($event);
    }

    public function hasActiveGraphLink(CalendarEvent $event): bool
    {
        $link = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

        return $link !== null
            && trim($link->providerEventId) !== ''
            && in_array($link->linkStatus, ['linked', 'updated'], true);
    }

    public function hasDeletedGraphLink(CalendarEvent $event): bool
    {
        $link = $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph');

        return $link !== null && $link->linkStatus === 'deleted';
    }

    public function hasAnyGraphLink(CalendarEvent $event): bool
    {
        return $this->eventLinkRepository->findByEventAndProvider($event->id, 'microsoft_graph') !== null;
    }

    public function hasGraphHistory(CalendarEvent $event): bool
    {
        return $this->syncJobRepository->hasMicrosoftGraphHistoryForEvent($event->id);
    }

    private function scheduleDeleteByProfile(CalendarEvent $event, string $profile): ?SyncJob
    {
        return match ($profile) {
            self::PROFILE_GRAPH_EVENT => $this->scheduleGraphEventDelete($event),
            default => null,
        };
    }

    public function publicationProfileForEvent(CalendarEvent $event): string
    {
        if ($event->sourceSystem === 'microsoft_graph') {
            return self::PROFILE_NONE;
        }

        $metadataProfile = CalendarEventGraphMetadata::string($event->metadata, 'graph_publication_profile');
        if ($metadataProfile !== null) {
            return $this->normalizePublicationProfile($metadataProfile);
        }

        if ($event->calendarAccountId !== null) {
            return self::PROFILE_GRAPH_EVENT;
        }

        return self::PROFILE_NONE;
    }

    private function publicationProfile(CalendarEvent $event): string
    {
        return $this->publicationProfileForEvent($event);
    }

    private function normalizePublicationProfile(string $profile): string
    {
        return match ($profile) {
            self::PROFILE_GRAPH_EVENT, 'graph_event', 'default' => self::PROFILE_GRAPH_EVENT,
            default => self::PROFILE_NONE,
        };
    }

    private function scheduleGraphEventCreate(CalendarEvent $event): SyncJob
    {
        $this->assertCalendarAccount($event, 'calendar events');

        $syncJob = $this->createPending($event, SyncJobType::GRAPH_EVENT_CREATE->value, 'create');
        DispatchCreateCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleGraphEventUpdate(CalendarEvent $event): SyncJob
    {
        $this->assertCalendarAccount($event, 'calendar events');

        if (! $this->hasActiveGraphLink($event)) {
            return $this->scheduleGraphEventCreate($event);
        }

        $syncJob = $this->createPending($event, SyncJobType::GRAPH_EVENT_UPDATE->value, 'update');
        DispatchUpdateCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleGraphEventDelete(CalendarEvent $event): SyncJob
    {
        $syncJob = $this->createPending($event, SyncJobType::GRAPH_EVENT_DELETE->value, 'delete');
        DispatchDeleteCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function createPending(CalendarEvent $event, string $jobType, string $operation): SyncJob
    {
        return $this->syncJobWriteRepository->createPending(
            jobType: $jobType,
            sourceSystem: $event->sourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $event->calendarAccountId,
                'operation' => $operation,
            ],
            calendarAccountId: $event->calendarAccountId,
        );
    }

    private function assertCalendarAccount(CalendarEvent $event, string $label): void
    {
        if ($event->calendarAccountId !== null) {
            return;
        }

        throw ValidationException::withMessages([
            'calendar_account_id' => ["The calendar_account_id field is required for {$label}."],
        ]);
    }
}
