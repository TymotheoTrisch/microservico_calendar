<?php

namespace App\Application\Contracts;

use App\Application\DTOs\CalendarEventQueryFilters;
use App\Domain\CalendarEvent\Entities\CalendarEvent;

interface CalendarEventRepositoryInterface
{
    public function create(CalendarEvent $event): CalendarEvent;

    public function update(CalendarEvent $event): CalendarEvent;

    public function findById(string $eventId): ?CalendarEvent;

    public function findByIdIncludingDeleted(string $eventId): ?CalendarEvent;

    public function findByIdempotencyKey(string $sourceSystem, string $idempotencyKey): ?CalendarEvent;

    public function findByIdempotencyKeyIncludingDeleted(string $sourceSystem, string $idempotencyKey): ?CalendarEvent;

    public function findByExternalReference(string $sourceSystem, string $externalReference): ?CalendarEvent;

    public function findByCalendarAccountAndExternalReference(string $calendarAccountId, string $externalReference): ?CalendarEvent;

    public function softDelete(string $eventId): bool;

    public function refreshOrganizationSnapshotForCalendarAccount(\App\Domain\CalendarAccount\Entities\CalendarAccount $calendarAccount): int;

    /**
     * @return array<int, CalendarEvent>
     */
    public function search(CalendarEventQueryFilters $filters): array;
}
