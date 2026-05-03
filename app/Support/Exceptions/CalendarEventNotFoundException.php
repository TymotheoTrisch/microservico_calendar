<?php

namespace App\Support\Exceptions;

use RuntimeException;

class CalendarEventNotFoundException extends RuntimeException
{
    public function __construct(string $eventId)
    {
        parent::__construct("Calendar event {$eventId} was not found.");
    }
}
