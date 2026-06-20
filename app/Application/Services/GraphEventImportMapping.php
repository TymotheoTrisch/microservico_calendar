<?php

namespace App\Application\Services;

use App\Domain\CalendarEvent\Entities\CalendarEvent;

final readonly class GraphEventImportMapping
{
    /**
     * @param  array<string, mixed>  $timezoneAuditMetadata
     */
    public function __construct(
        public CalendarEvent $event,
        public bool $timezoneFallback,
        public array $timezoneAuditMetadata,
    ) {
    }
}
