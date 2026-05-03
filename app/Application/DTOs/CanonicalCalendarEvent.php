<?php

namespace App\Application\DTOs;

final readonly class CanonicalCalendarEvent
{
    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>|null  $location
     * @param  array<int, array<string, mixed>>|null  $locations
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @param  array<string, mixed>|null  $onlineMeeting
     * @param  array<string, mixed>|null  $recurrence
     * @param  array<string, mixed>|null  $responseStatus
     * @param  array<string, mixed>|null  $organizer
     * @param  array<string, mixed>|null  $publication
     * @param  array<string, mixed>|null  $publicationDiagnostics
     */
    public function __construct(
        public string $id,
        public ?string $calendarAccountId,
        public ?string $ownerEmail,
        public ?string $teamCode,
        public ?string $teamName,
        public ?string $sectorCode,
        public ?string $sectorName,
        public ?string $leaderEmail,
        public ?string $organizationResolutionStatus,
        public string $eventType,
        public string $authority,
        public string $sourceSystem,
        public string $title,
        public ?string $description,
        public string $startsAt,
        public string $endsAt,
        public string $timezone,
        public bool $isAllDay,
        public string $status,
        public ?string $idempotencyKey,
        public ?string $externalReference,
        public ?array $metadata,
        public string $descriptionFormat,
        public bool $responseRequested,
        public bool $allowNewTimeProposals,
        public bool $hideAttendees,
        public string $importance,
        public string $sensitivity,
        public string $showAs,
        public ?array $location,
        public ?array $locations,
        public ?array $attendees,
        public bool $isOnlineMeeting,
        public string $onlineMeetingProvider,
        public ?array $onlineMeeting,
        public ?array $recurrence,
        public ?array $responseStatus,
        public ?array $organizer,
        public ?bool $isOrganizer,
        public ?array $publication,
        public string $createdAt,
        public string $updatedAt,
        public ?string $deletedAt,
        public ?array $publicationDiagnostics = null,
    ) {
    }
}
