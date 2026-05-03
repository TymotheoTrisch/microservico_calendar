<?php

namespace App\Application\Contracts;

use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use DateTimeImmutable;

interface CalendarEventReadModelRepositoryInterface
{
    public function upsert(CalendarEvent $event, ?CalendarAccount $account = null, ?string $providerEventId = null): void;

    public function markDeleted(string $calendarEventId, DateTimeImmutable $deletedAt): void;

    public function refreshOrganizationSnapshotForCalendarAccount(CalendarAccount $calendarAccount): int;

    /**
     * @return array<int, CanonicalCalendarEvent>
     */
    public function search(CalendarEventQueryFilters $filters): array;
}
