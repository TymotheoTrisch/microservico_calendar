<?php

namespace App\Application\Services;

use App\Domain\CalendarEvent\Enums\EventType;
use App\Integrations\MicrosoftGraph\Support\MicrosoftGraphCategoryCatalog;

class ExternalGraphEventClassifier
{
    public function __construct(
        private readonly MicrosoftGraphCategoryCatalog $categoryCatalog,
    ) {
    }

    /**
     * @param  array<int, string>|null  $categories
     */
    public function classify(string $subject, bool $isAllDay, ?array $categories = null): EventType
    {
        $categorizedEventType = $this->categoryCatalog->eventTypeFromCategories($categories);

        if ($categorizedEventType !== null) {
            return $categorizedEventType;
        }

        if ($isAllDay && str_contains(strtolower($subject), 'holiday')) {
            return EventType::HOLIDAY;
        }

        return EventType::PERSONAL_EVENT;
    }
}
