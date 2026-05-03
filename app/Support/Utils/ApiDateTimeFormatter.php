<?php

namespace App\Support\Utils;

use DateTimeImmutable;
use DateTimeZone;

class ApiDateTimeFormatter
{
    public function __construct(
        private readonly WindowsTimeZoneMapper $timeZoneMapper,
    ) {
    }

    public function formatForEvent(string $dateTime, ?string $eventTimezone): string
    {
        return $this->format($dateTime, $eventTimezone);
    }

    public function formatForApplication(string $dateTime): string
    {
        return $this->format($dateTime, (string) config('app.timezone', 'UTC'));
    }

    /**
     * @param  array<string, mixed>|null  $publication
     * @return array<string, mixed>|null
     */
    public function formatPublication(?array $publication): ?array
    {
        if ($publication === null) {
            return null;
        }

        if (is_string($publication['last_synced_at'] ?? null)) {
            $publication['last_synced_at'] = $this->formatForApplication($publication['last_synced_at']);
        }

        if (is_string($publication['last_attempted_at'] ?? null)) {
            $publication['last_attempted_at'] = $this->formatForApplication($publication['last_attempted_at']);
        }

        if (is_string($publication['last_success_at'] ?? null)) {
            $publication['last_success_at'] = $this->formatForApplication($publication['last_success_at']);
        }

        return $publication;
    }

    private function format(string $dateTime, ?string $timeZone): string
    {
        $instant = new DateTimeImmutable($dateTime);

        return $instant->setTimezone($this->resolveTimeZone($timeZone))->format(DATE_ATOM);
    }

    private function resolveTimeZone(?string $timeZone): DateTimeZone
    {
        return $this->timeZoneMapper->resolve($timeZone);
    }
}
