<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\SyncJobRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Domain\Shared\Entities\SyncJob;
use App\Jobs\DispatchCreateBlackoutPeriodGraphEventJob;
use App\Jobs\DispatchCreateCalendarGlobalGraphEventJob;
use App\Jobs\DispatchCreateHomeOfficeGraphEventJob;
use App\Jobs\DispatchDeleteBlackoutPeriodGraphEventJob;
use App\Jobs\DispatchDeleteCalendarGlobalGraphEventJob;
use App\Jobs\DispatchDeleteHomeOfficeGraphEventJob;
use App\Jobs\DispatchUpdateBlackoutPeriodGraphEventJob;
use App\Jobs\DispatchUpdateCalendarGlobalGraphEventJob;
use App\Jobs\DispatchUpdateHomeOfficeGraphEventJob;
use App\Support\Utils\CalendarEventGraphMetadata;
use Illuminate\Validation\ValidationException;

class CalendarEventGraphPublicationScheduler
{
    private const PROFILE_NONE = 'none';
    private const PROFILE_GRAPH_EVENT = 'calendar_event';
    private const PROFILE_PRESENCE = 'presence';
    private const PROFILE_BLACKOUT = 'blackout_period';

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
            self::PROFILE_PRESENCE => $this->schedulePresenceCreate($event),
            self::PROFILE_BLACKOUT => $this->scheduleBlackoutCreate($event),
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
            self::PROFILE_PRESENCE => $this->schedulePresenceUpdate($updatedEvent),
            self::PROFILE_BLACKOUT => $this->scheduleBlackoutUpdate($updatedEvent),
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
            self::PROFILE_PRESENCE => $this->schedulePresenceDelete($event),
            self::PROFILE_BLACKOUT => $this->scheduleBlackoutDelete($event),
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

        if ($event->eventType === EventType::BLACKOUT_PERIOD) {
            return self::PROFILE_BLACKOUT;
        }

        if (in_array($event->eventType, [EventType::HOME_OFFICE, EventType::HOLIDAY], true)) {
            return self::PROFILE_PRESENCE;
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
            self::PROFILE_GRAPH_EVENT, 'graph_event' => self::PROFILE_GRAPH_EVENT,
            self::PROFILE_PRESENCE => self::PROFILE_PRESENCE,
            self::PROFILE_BLACKOUT, 'blackout' => self::PROFILE_BLACKOUT,
            default => self::PROFILE_NONE,
        };
    }

    private function scheduleGraphEventCreate(CalendarEvent $event): SyncJob
    {
        $this->assertCalendarAccount($event, 'calendar events');

        $syncJob = $this->createPending($event, 'graph_calendar_global_create', 'create');
        DispatchCreateCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleGraphEventUpdate(CalendarEvent $event): SyncJob
    {
        $this->assertCalendarAccount($event, 'calendar events');

        if (! $this->hasActiveGraphLink($event)) {
            return $this->scheduleGraphEventCreate($event);
        }

        $syncJob = $this->createPending($event, 'graph_calendar_global_update', 'update');
        DispatchUpdateCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleGraphEventDelete(CalendarEvent $event): SyncJob
    {
        $syncJob = $this->createPending($event, 'graph_calendar_global_delete', 'delete');
        DispatchDeleteCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function schedulePresenceCreate(CalendarEvent $event): SyncJob
    {
        $this->assertCalendarAccount($event, 'presence events');

        $syncJob = $this->createPending($event, 'graph_home_office_create', 'create');
        DispatchCreateHomeOfficeGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function schedulePresenceUpdate(CalendarEvent $event): SyncJob
    {
        $this->assertCalendarAccount($event, 'presence events');

        $syncJob = $this->createPending($event, 'graph_home_office_update', 'update');
        DispatchUpdateHomeOfficeGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function schedulePresenceDelete(CalendarEvent $event): SyncJob
    {
        $syncJob = $this->createPending($event, 'graph_home_office_delete', 'delete');
        DispatchDeleteHomeOfficeGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleBlackoutCreate(CalendarEvent $event): ?SyncJob
    {
        if (! $this->isPublishingEnabled($event)) {
            return null;
        }

        $syncJob = $this->createPending($event, 'graph_blackout_period_create', 'create');
        DispatchCreateBlackoutPeriodGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleBlackoutUpdate(CalendarEvent $event): ?SyncJob
    {
        if (! $this->isPublishingEnabled($event)) {
            return null;
        }

        $syncJob = $this->createPending($event, 'graph_blackout_period_update', 'update');
        DispatchUpdateBlackoutPeriodGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

        return $syncJob;
    }

    private function scheduleBlackoutDelete(CalendarEvent $event): SyncJob
    {
        $syncJob = $this->createPending($event, 'graph_blackout_period_delete', 'delete');
        DispatchDeleteBlackoutPeriodGraphEventJob::dispatch($event->id, $syncJob->id, $event->sourceSystem);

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

    private function isPublishingEnabled(CalendarEvent $event): bool
    {
        $this->assertCalendarAccount($event, 'blackout_period events');

        $account = $this->calendarAccountRepository->findById((string) $event->calendarAccountId);

        if ($account === null) {
            throw ValidationException::withMessages([
                'calendar_account_id' => ['The provided calendar_account_id does not exist.'],
            ]);
        }

        return $account->syncEnabled;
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
