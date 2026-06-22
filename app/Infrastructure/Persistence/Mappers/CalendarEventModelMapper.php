<?php

namespace App\Infrastructure\Persistence\Mappers;

use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Enums\EventAuthority;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Support\Utils\CalendarEventGraphMetadata;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

class CalendarEventModelMapper
{
    public function toDomain(CalendarEventModel $model): CalendarEvent
    {
        return new CalendarEvent(
            id: (string) $model->getAttribute('id'),
            calendarAccountId: $model->getAttribute('calendar_account_id'),
            ownerEmail: $model->getAttribute('owner_email'),
            teamCode: $model->getAttribute('team_code'),
            teamName: $model->getAttribute('team_name'),
            sectorCode: $model->getAttribute('sector_code'),
            sectorName: $model->getAttribute('sector_name'),
            leaderEmail: $model->getAttribute('leader_email'),
            organizationResolutionStatus: $model->getAttribute('organization_resolution_status'),
            eventType: EventType::from((string) $model->getAttribute('event_type')),
            authority: EventAuthority::from((string) $model->getAttribute('authority')),
            sourceSystem: (string) $model->getAttribute('source_system'),
            title: (string) $model->getAttribute('title'),
            description: $model->getAttribute('description'),
            startsAt: $this->dateTimeFromStorage($model, 'starts_at'),
            endsAt: $this->dateTimeFromStorage($model, 'ends_at'),
            timezone: (string) $model->getAttribute('timezone'),
            isAllDay: (bool) $model->getAttribute('is_all_day'),
            status: CalendarEventStatus::from((string) $model->getAttribute('status')),
            idempotencyKey: $model->getAttribute('idempotency_key'),
            externalReference: $model->getAttribute('external_reference'),
            metadata: CalendarEventGraphMetadata::withGraphData(
                $model->getAttribute('metadata'),
                [
                    'description_format' => $model->getAttribute('description_format'),
                    'response_requested' => $model->getAttribute('response_requested'),
                    'allow_new_time_proposals' => $model->getAttribute('allow_new_time_proposals'),
                    'hide_attendees' => $model->getAttribute('hide_attendees'),
                    'importance' => $model->getAttribute('importance'),
                    'sensitivity' => $model->getAttribute('sensitivity'),
                    'show_as' => $model->getAttribute('show_as'),
                    'locations' => $model->getAttribute('locations'),
                    'is_online_meeting' => $model->getAttribute('is_online_meeting'),
                    'online_meeting_provider' => $model->getAttribute('online_meeting_provider'),
                    'online_meeting' => $model->getAttribute('online_meeting'),
                    'recurrence' => $model->getAttribute('recurrence'),
                    'response_status' => $model->getAttribute('response_status'),
                    'organizer' => $model->getAttribute('organizer'),
                    'is_organizer' => $model->getAttribute('is_organizer'),
                ],
            ),
            location: $model->getAttribute('location'),
            attendees: $model->getAttribute('attendees'),
            createdAt: $this->dateTimeFromStorage($model, 'created_at'),
            updatedAt: $this->dateTimeFromStorage($model, 'updated_at'),
            deletedAt: $model->getAttribute('deleted_at') !== null
                ? $this->dateTimeFromStorage($model, 'deleted_at')
                : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toPersistenceAttributes(CalendarEvent $event): array
    {
        return [
            'id' => $event->id,
            'calendar_account_id' => $event->calendarAccountId,
            'owner_email' => $event->ownerEmail,
            'team_code' => $this->normalizeOrganizationCode($event->teamCode),
            'team_name' => $event->teamName,
            'sector_code' => $this->normalizeOrganizationCode($event->sectorCode),
            'sector_name' => $event->sectorName,
            'leader_email' => $event->leaderEmail,
            'organization_resolution_status' => $event->organizationResolutionStatus,
            'event_type' => $event->eventType->value,
            'authority' => $event->authority->value,
            'source_system' => $event->sourceSystem,
            'title' => $event->title,
            'description' => $event->description,
            'starts_at' => $this->formatForPersistence($event->startsAt),
            'ends_at' => $this->formatForPersistence($event->endsAt),
            'timezone' => $event->timezone,
            'is_all_day' => $event->isAllDay,
            'status' => $event->status->value,
            'idempotency_key' => $event->idempotencyKey,
            'external_reference' => $event->externalReference,
            'metadata' => CalendarEventGraphMetadata::publicMetadata($event->metadata),
            'description_format' => CalendarEventGraphMetadata::string($event->metadata, 'description_format', 'text'),
            'response_requested' => CalendarEventGraphMetadata::bool($event->metadata, 'response_requested', true),
            'allow_new_time_proposals' => CalendarEventGraphMetadata::bool($event->metadata, 'allow_new_time_proposals', true),
            'hide_attendees' => CalendarEventGraphMetadata::bool($event->metadata, 'hide_attendees', false),
            'importance' => CalendarEventGraphMetadata::string($event->metadata, 'importance', 'normal'),
            'sensitivity' => CalendarEventGraphMetadata::string($event->metadata, 'sensitivity', 'normal'),
            'show_as' => CalendarEventGraphMetadata::string($event->metadata, 'show_as', 'busy'),
            'location' => $event->location,
            'locations' => CalendarEventGraphMetadata::list($event->metadata, 'locations'),
            'attendees' => $event->attendees,
            'is_online_meeting' => CalendarEventGraphMetadata::bool($event->metadata, 'is_online_meeting', false),
            'online_meeting_provider' => CalendarEventGraphMetadata::string($event->metadata, 'online_meeting_provider', 'unknown'),
            'online_meeting' => CalendarEventGraphMetadata::map($event->metadata, 'online_meeting'),
            'recurrence' => CalendarEventGraphMetadata::map($event->metadata, 'recurrence'),
            'response_status' => CalendarEventGraphMetadata::map($event->metadata, 'response_status'),
            'organizer' => CalendarEventGraphMetadata::map($event->metadata, 'organizer'),
            'is_organizer' => CalendarEventGraphMetadata::bool($event->metadata, 'is_organizer'),
            'created_at' => $this->formatForPersistence($event->createdAt),
            'updated_at' => $this->formatForPersistence($event->updatedAt),
            'deleted_at' => $event->deletedAt !== null
                ? $this->formatForPersistence($event->deletedAt)
                : null,
        ];
    }

    private function formatForPersistence(DateTimeImmutable $value): string
    {
        return $value
            ->setTimezone($this->persistenceTimeZone())
            ->format('Y-m-d H:i:s');
    }

    private function dateTimeFromStorage(CalendarEventModel $model, string $attribute): DateTimeImmutable
    {
        $raw = $model->getRawOriginal($attribute);
        $timezone = $this->persistenceTimeZone();

        if (is_string($raw) && trim($raw) !== '') {
            return new DateTimeImmutable($raw, $timezone);
        }

        return DateTimeImmutable::createFromInterface($model->getAttribute($attribute))
            ->setTimezone($timezone);
    }

    private function persistenceTimeZone(): DateTimeZone
    {
        return new DateTimeZone((string) config('database.connections.pgsql.timezone', config('app.timezone', 'UTC')));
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
