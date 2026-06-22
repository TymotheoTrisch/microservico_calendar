<?php

namespace App\Support\Exceptions;

use RuntimeException;

final class CalendarSearchFilterNotFoundException extends RuntimeException
{
    public function __construct(
        public readonly string $filter,
        public readonly string $value,
    ) {
        parent::__construct("Calendar search filter {$filter}={$value} was not found.");
    }

    public function errorCode(): string
    {
        return match ($this->filter) {
            'team_code' => 'TEAM_NOT_FOUND',
            'sector_code' => 'SECTOR_NOT_FOUND',
            default => 'CALENDAR_ACCOUNT_NOT_FOUND',
        };
    }

    public function safeMessage(): string
    {
        return match ($this->filter) {
            'team_code' => 'The informed team does not exist in the database.',
            'sector_code' => 'The informed sector does not exist in the database.',
            default => 'The informed calendar account does not exist in the database.',
        };
    }
}
