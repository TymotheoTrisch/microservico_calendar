<?php

namespace App\Application\Contracts;

use App\Domain\CalendarAccount\Entities\CalendarAccount;

interface CalendarAccountRepositoryInterface
{
    public function findById(string $calendarAccountId): ?CalendarAccount;

    public function findByOwnerEmail(string $ownerEmail): ?CalendarAccount;

    public function findByIdIncludingArchived(string $calendarAccountId): ?CalendarAccount;

    public function findByOwnerEmailIncludingArchived(string $ownerEmail): ?CalendarAccount;

    public function existsByTeamCode(string $teamCode): bool;

    public function existsBySectorCode(string $sectorCode): bool;

    public function create(CalendarAccount $calendarAccount): CalendarAccount;

    public function update(CalendarAccount $calendarAccount): CalendarAccount;

    public function archive(string $calendarAccountId): CalendarAccount;

    /**
     * @return array<int, CalendarAccount>
     */
    public function findSyncEnabled(): array;

}
