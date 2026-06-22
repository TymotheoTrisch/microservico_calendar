<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\CalendarEventReadModelRepositoryInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Infrastructure\Persistence\Models\CalendarEventReadModelModel;
use App\Support\Utils\CalendarEventGraphMetadata;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Str;

class EloquentCalendarEventReadModelRepository implements CalendarEventReadModelRepositoryInterface
{
    public function upsert(CalendarEvent $event, ?CalendarAccount $account = null, ?string $providerEventId = null): void
    {
        $model = CalendarEventReadModelModel::query()
            ->where('calendar_event_id', $event->id)
            ->first();

        if ($model === null) {
            $model = new CalendarEventReadModelModel();
            $model->id = (string) Str::uuid();
            $model->calendar_event_id = $event->id;
        }

        $model->calendar_account_id = $event->calendarAccountId;
        $model->provider_event_id = $providerEventId ?? $model->provider_event_id;
        $model->owner_email = $event->ownerEmail ?? $account?->ownerEmail;
        $model->team_code = $this->normalizeOrganizationCode($event->teamCode ?? $account?->teamCode);
        $model->team_name = $event->teamName ?? $account?->teamName;
        $model->sector_code = $this->normalizeOrganizationCode($event->sectorCode ?? $account?->sectorCode);
        $model->sector_name = $event->sectorName ?? $account?->sectorName;
        $model->leader_email = $event->leaderEmail ?? $account?->leaderEmail;
        $model->organization_resolution_status = $event->organizationResolutionStatus
            ?? $account?->organizationResolutionStatus->value;
        $model->event_type = $event->eventType->value;
        $model->authority = $event->authority->value;
        $model->source_system = $event->sourceSystem;
        $model->title = $event->title;
        $model->description = $event->description;
        $model->starts_at = $this->formatForPersistence($event->startsAt);
        $model->ends_at = $this->formatForPersistence($event->endsAt);
        $model->timezone = $event->timezone;
        $model->is_all_day = $event->isAllDay;
        $model->status = $event->status->value;
        $model->metadata = CalendarEventGraphMetadata::publicMetadata($event->metadata);
        $model->description_format = CalendarEventGraphMetadata::string($event->metadata, 'description_format', 'text');
        $model->location = $event->location;
        $model->locations = CalendarEventGraphMetadata::list($event->metadata, 'locations');
        $model->attendees = $event->attendees;
        $model->response_requested = CalendarEventGraphMetadata::bool($event->metadata, 'response_requested', true);
        $model->allow_new_time_proposals = CalendarEventGraphMetadata::bool($event->metadata, 'allow_new_time_proposals', true);
        $model->hide_attendees = CalendarEventGraphMetadata::bool($event->metadata, 'hide_attendees', false);
        $model->importance = CalendarEventGraphMetadata::string($event->metadata, 'importance', 'normal');
        $model->sensitivity = CalendarEventGraphMetadata::string($event->metadata, 'sensitivity', 'normal');
        $model->show_as = CalendarEventGraphMetadata::string($event->metadata, 'show_as', 'busy');
        $model->is_online_meeting = CalendarEventGraphMetadata::bool($event->metadata, 'is_online_meeting', false);
        $model->online_meeting_provider = CalendarEventGraphMetadata::string($event->metadata, 'online_meeting_provider', 'unknown');
        $model->online_meeting = CalendarEventGraphMetadata::map($event->metadata, 'online_meeting');
        $model->recurrence = CalendarEventGraphMetadata::map($event->metadata, 'recurrence');
        $model->response_status = CalendarEventGraphMetadata::map($event->metadata, 'response_status');
        $model->organizer = CalendarEventGraphMetadata::map($event->metadata, 'organizer');
        $model->is_organizer = CalendarEventGraphMetadata::bool($event->metadata, 'is_organizer');
        $model->deleted_at = $event->deletedAt !== null
            ? $this->formatForPersistence($event->deletedAt)
            : null;
        $model->save();
    }

    public function markDeleted(string $calendarEventId, DateTimeImmutable $deletedAt): void
    {
        CalendarEventReadModelModel::query()
            ->where('calendar_event_id', $calendarEventId)
            ->update([
                'deleted_at' => $this->formatForPersistence($deletedAt),
                'updated_at' => now(),
            ]);
    }

    public function refreshOrganizationSnapshotForCalendarAccount(CalendarAccount $calendarAccount): int
    {
        return CalendarEventReadModelModel::query()
            ->where('calendar_account_id', $calendarAccount->id)
            ->update([
                'owner_email' => $calendarAccount->ownerEmail,
                'team_code' => $this->normalizeOrganizationCode($calendarAccount->teamCode),
                'team_name' => $calendarAccount->teamName,
                'sector_code' => $this->normalizeOrganizationCode($calendarAccount->sectorCode),
                'sector_name' => $calendarAccount->sectorName,
                'leader_email' => $calendarAccount->leaderEmail,
                'organization_resolution_status' => $calendarAccount->organizationResolutionStatus->value,
                'updated_at' => now(),
            ]);
    }

    public function search(CalendarEventQueryFilters $filters): array
    {
        $query = CalendarEventReadModelModel::query();

        if ($filters->forceEmpty) {
            $query->whereRaw('1 = 0');
        }

        if ($filters->sourceSystem !== null) {
            $query->where('source_system', $filters->sourceSystem);
        }

        if ($filters->allowedSourceSystems !== []) {
            $query->whereIn('source_system', $filters->allowedSourceSystems);
        }

        if ($filters->eventType !== null) {
            $query->where('event_type', $filters->eventType->value);
        }

        if ($filters->status !== null) {
            $query->where('status', $filters->status->value);
        }

        if ($filters->calendarAccountId !== null) {
            $query->where('calendar_account_id', $filters->calendarAccountId);
        }

        if ($filters->ownerEmail !== null) {
            $query->where('owner_email', $filters->ownerEmail);
        }

        if ($filters->teamCode !== null) {
            $query->where('team_code', $filters->teamCode);
        }

        if ($filters->sectorCode !== null) {
            $query->where('sector_code', $filters->sectorCode);
        }

        if (
            $filters->allowedOwnerEmails !== []
            || $filters->allowedTeamCodes !== []
            || $filters->allowedSectorCodes !== []
        ) {
            $query->where(function ($query) use ($filters): void {
                if ($filters->allowedOwnerEmails !== []) {
                    $query->orWhereIn('owner_email', $filters->allowedOwnerEmails);
                }

                if ($filters->allowedTeamCodes !== []) {
                    $query->orWhereIn('team_code', $filters->allowedTeamCodes);
                }

                if ($filters->allowedSectorCodes !== []) {
                    $query->orWhereIn('sector_code', $filters->allowedSectorCodes);
                }
            });
        }

        if ($filters->startsAt !== null && $filters->endsAt !== null) {
            $query
                ->where('starts_at', '<', $filters->endsAt)
                ->where('ends_at', '>', $filters->startsAt);
        }

        $models = $query
            ->whereNull('deleted_at')
            ->orderBy('starts_at')
            ->orderBy('owner_email')
            ->orderBy('created_at')
            ->orderBy('calendar_event_id')
            ->get();

        return $models->map(function (CalendarEventReadModelModel $model): CanonicalCalendarEvent {
            return new CanonicalCalendarEvent(
                id: (string) $model->getAttribute('calendar_event_id'),
                calendarAccountId: $model->getAttribute('calendar_account_id'),
                ownerEmail: $model->getAttribute('owner_email'),
                teamCode: $model->getAttribute('team_code'),
                teamName: $model->getAttribute('team_name'),
                sectorCode: $model->getAttribute('sector_code'),
                sectorName: $model->getAttribute('sector_name'),
                leaderEmail: $model->getAttribute('leader_email'),
                organizationResolutionStatus: $model->getAttribute('organization_resolution_status'),
                eventType: (string) $model->getAttribute('event_type'),
                authority: (string) $model->getAttribute('authority'),
                sourceSystem: (string) $model->getAttribute('source_system'),
                title: (string) $model->getAttribute('title'),
                description: $model->getAttribute('description'),
                startsAt: $this->dateTimeFromStorage($model, 'starts_at')->format(DateTimeInterface::ATOM),
                endsAt: $this->dateTimeFromStorage($model, 'ends_at')->format(DateTimeInterface::ATOM),
                timezone: (string) $model->getAttribute('timezone'),
                isAllDay: (bool) $model->getAttribute('is_all_day'),
                status: (string) $model->getAttribute('status'),
                idempotencyKey: null,
                externalReference: $model->getAttribute('provider_event_id'),
                metadata: $model->getAttribute('metadata'),
                descriptionFormat: (string) $model->getAttribute('description_format'),
                responseRequested: (bool) $model->getAttribute('response_requested'),
                allowNewTimeProposals: (bool) $model->getAttribute('allow_new_time_proposals'),
                hideAttendees: (bool) $model->getAttribute('hide_attendees'),
                importance: (string) $model->getAttribute('importance'),
                sensitivity: (string) $model->getAttribute('sensitivity'),
                showAs: (string) $model->getAttribute('show_as'),
                location: $model->getAttribute('location'),
                locations: $model->getAttribute('locations'),
                attendees: $model->getAttribute('attendees'),
                isOnlineMeeting: (bool) $model->getAttribute('is_online_meeting'),
                onlineMeetingProvider: (string) $model->getAttribute('online_meeting_provider'),
                onlineMeeting: $model->getAttribute('online_meeting'),
                recurrence: $model->getAttribute('recurrence'),
                responseStatus: $model->getAttribute('response_status'),
                organizer: $model->getAttribute('organizer'),
                isOrganizer: $model->getAttribute('is_organizer'),
                publication: null,
                createdAt: DateTimeImmutable::createFromInterface($model->getAttribute('created_at'))->format(DateTimeInterface::ATOM),
                updatedAt: DateTimeImmutable::createFromInterface($model->getAttribute('updated_at'))->format(DateTimeInterface::ATOM),
                deletedAt: null,
                publicationDiagnostics: null,
            );
        })->all();
    }

    private function formatForPersistence(DateTimeImmutable $value): string
    {
        return $value
            ->setTimezone(new DateTimeZone((string) config('database.connections.pgsql.timezone', config('app.timezone', 'UTC'))))
            ->format('Y-m-d H:i:s');
    }

    private function dateTimeFromStorage(CalendarEventReadModelModel $model, string $attribute): DateTimeImmutable
    {
        $raw = $model->getRawOriginal($attribute);
        $timezone = new DateTimeZone((string) config('database.connections.pgsql.timezone', config('app.timezone', 'UTC')));

        if (is_string($raw) && trim($raw) !== '') {
            return new DateTimeImmutable($raw, $timezone);
        }

        return DateTimeImmutable::createFromInterface($model->getAttribute($attribute))
            ->setTimezone($timezone);
    }

    private function normalizeOrganizationCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}
