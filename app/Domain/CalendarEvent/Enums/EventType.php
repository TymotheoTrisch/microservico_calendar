<?php

namespace App\Domain\CalendarEvent\Enums;

enum EventType: string
{
    case PERSONAL_EVENT = 'personal_event';
    case HOME_OFFICE = 'home_office';
    case HOLIDAY = 'holiday';
    case BLACKOUT_PERIOD = 'blackout_period';
}
