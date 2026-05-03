<?php

namespace App\Domain\CalendarEvent\Enums;

enum CalendarEventStatus: string
{
    case ACTIVE = 'active';
    case CANCELLED = 'cancelled';
}
