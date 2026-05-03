<?php

namespace App\Support\Utils;

use DateTimeZone;

class WindowsTimeZoneMapper
{
    /**
     * @var array<string, string>
     */
    private const DEFAULT_WINDOWS_TO_IANA = [
        'argentina standard time' => 'America/Argentina/Buenos_Aires',
        'central standard time' => 'America/Chicago',
        'coordinated universal time' => 'UTC',
        'e. south america standard time' => 'America/Sao_Paulo',
        'eastern standard time' => 'America/New_York',
        'gmt standard time' => 'Europe/London',
        'montevideo standard time' => 'America/Montevideo',
        'mountain standard time' => 'America/Denver',
        'pacific sa standard time' => 'America/Santiago',
        'pacific standard time' => 'America/Los_Angeles',
        'paraguay standard time' => 'America/Asuncion',
        'romance standard time' => 'Europe/Paris',
        'sa eastern standard time' => 'America/Cayenne',
        'utc' => 'UTC',
        'w. europe standard time' => 'Europe/Berlin',
    ];

    public function toIana(?string $timeZone): ?string
    {
        $normalized = $this->normalize($timeZone);

        if ($normalized === null) {
            return null;
        }

        if ($this->isIana($normalized)) {
            return $normalized;
        }

        return $this->windowsToIanaMap()[mb_strtolower($normalized)] ?? null;
    }

    public function isKnownWindows(?string $timeZone): bool
    {
        $normalized = $this->normalize($timeZone);

        return $normalized !== null
            && ! $this->isIana($normalized)
            && array_key_exists(mb_strtolower($normalized), $this->windowsToIanaMap());
    }

    public function resolve(?string $timeZone, string $fallback = 'UTC'): DateTimeZone
    {
        return new DateTimeZone($this->toIana($timeZone) ?? $fallback);
    }

    private function isIana(string $timeZone): bool
    {
        return in_array($timeZone, DateTimeZone::listIdentifiers(), true);
    }

    /**
     * @return array<string, string>
     */
    private function windowsToIanaMap(): array
    {
        $overrides = config('services.microsoft_graph.windows_timezone_map', []);

        if (! is_array($overrides)) {
            $overrides = [];
        }

        $normalizedOverrides = [];

        foreach ($overrides as $windowsTimeZone => $ianaTimeZone) {
            if (! is_string($windowsTimeZone) || ! is_string($ianaTimeZone)) {
                continue;
            }

            $windows = $this->normalize($windowsTimeZone);
            $iana = $this->normalize($ianaTimeZone);

            if ($windows === null || $iana === null || ! $this->isIana($iana)) {
                continue;
            }

            $normalizedOverrides[mb_strtolower($windows)] = $iana;
        }

        return array_replace(self::DEFAULT_WINDOWS_TO_IANA, $normalizedOverrides);
    }

    private function normalize(?string $timeZone): ?string
    {
        if ($timeZone === null) {
            return null;
        }

        $normalized = trim($timeZone);

        return $normalized === '' ? null : $normalized;
    }
}
