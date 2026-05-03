<?php

namespace App\Domain\CalendarEvent\Policies;

use App\Domain\CalendarEvent\Enums\EventAuthority;
use App\Domain\CalendarEvent\Enums\EventType;

class EventAuthorityPolicy
{
    public function resolve(EventType $eventType, ?string $sourceSystem = null): EventAuthority
    {
        if ($this->isCalendarGlobalSource($sourceSystem)) {
            return EventAuthority::MICROSOFT_GRAPH_PRECEDENCE;
        }

        return match ($eventType) {
            EventType::HOME_OFFICE => EventAuthority::INTERNAL_SYSTEM,
            EventType::HOLIDAY => EventAuthority::MICROSOFT_GRAPH_PRECEDENCE,
            EventType::BLACKOUT_PERIOD => EventAuthority::INTERNAL_OPTIONAL_PUBLICATION,
            EventType::PERSONAL_EVENT => EventAuthority::EXTERNAL_SOURCE,
        };
    }

    public function canBeOverwrittenByGraph(EventType $eventType, ?string $sourceSystem = null): bool
    {
        if ($this->isCalendarGlobalSource($sourceSystem)) {
            return true;
        }

        return match ($eventType) {
            EventType::HOLIDAY, EventType::PERSONAL_EVENT => true,
            EventType::HOME_OFFICE, EventType::BLACKOUT_PERIOD => false,
        };
    }

    public function shouldPublishFromInternalToGraph(EventType $eventType, bool $syncEnabled): bool
    {
        return match ($eventType) {
            EventType::HOME_OFFICE => true,
            EventType::BLACKOUT_PERIOD => $syncEnabled,
            EventType::HOLIDAY => true,
            EventType::PERSONAL_EVENT => false,
        };
    }

    private function isCalendarGlobalSource(?string $sourceSystem): bool
    {
        return $sourceSystem === 'calendar_global';
    }
}
