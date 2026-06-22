<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Support\Exceptions\CalendarSearchFilterNotFoundException;

final class CalendarSearchFilterExistenceValidator
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
    ) {
    }

    public function validate(CalendarEventQueryFilters $filters): void
    {
        if (
            $filters->calendarAccountId !== null
            && $this->calendarAccountRepository->findById($filters->calendarAccountId) === null
        ) {
            throw new CalendarSearchFilterNotFoundException('calendar_account_id', $filters->calendarAccountId);
        }

        if (
            $filters->ownerEmail !== null
            && $this->calendarAccountRepository->findByOwnerEmail($filters->ownerEmail) === null
        ) {
            throw new CalendarSearchFilterNotFoundException('owner_email', $filters->ownerEmail);
        }

        if (
            $filters->teamCode !== null
            && ! $this->calendarAccountRepository->existsByTeamCode($filters->teamCode)
        ) {
            throw new CalendarSearchFilterNotFoundException('team_code', $filters->teamCode);
        }

        if (
            $filters->sectorCode !== null
            && ! $this->calendarAccountRepository->existsBySectorCode($filters->sectorCode)
        ) {
            throw new CalendarSearchFilterNotFoundException('sector_code', $filters->sectorCode);
        }
    }
}
