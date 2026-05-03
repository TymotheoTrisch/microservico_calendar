<?php

namespace App\Support\Exceptions;

use RuntimeException;

class CalendarAccountNotFoundException extends RuntimeException
{
    public function __construct(string $calendarAccountId)
    {
        parent::__construct("Calendar account {$calendarAccountId} was not found.");
    }
}
