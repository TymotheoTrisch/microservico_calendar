<?php

namespace App\Application\Contracts;

use App\Domain\CalendarEvent\Entities\EventLink;

interface EventLinkRepositoryInterface
{
    public function findByEventAndProvider(string $calendarEventId, string $provider): ?EventLink;

    public function findByProviderEventId(string $provider, string $providerEventId): ?EventLink;

    /**
     * @param  array<int, string>  $calendarEventIds
     * @return array<int, EventLink>
     */
    public function findByEventIdsAndProvider(array $calendarEventIds, string $provider): array;

    public function upsert(
        string $calendarEventId,
        string $provider,
        string $providerEventId,
        string $linkStatus,
        ?string $lastSyncedAt = null,
    ): EventLink;
}
