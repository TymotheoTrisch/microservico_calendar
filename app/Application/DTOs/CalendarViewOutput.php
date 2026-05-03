<?php

namespace App\Application\DTOs;

final readonly class CalendarViewOutput
{
    /**
     * @param  array<int, CanonicalCalendarEvent>  $items
     */
    public function __construct(
        public string $startsAt,
        public string $endsAt,
        public array $items,
    ) {
    }
}
