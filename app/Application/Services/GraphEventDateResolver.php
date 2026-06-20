<?php

namespace App\Application\Services;

use App\Support\Utils\WindowsTimeZoneMapper;
use DateTimeImmutable;

class GraphEventDateResolver
{
    public function __construct(
        private readonly WindowsTimeZoneMapper $timeZoneMapper,
    ) {
    }

    public function toDateTime(?string $value, DateTimeImmutable $fallback, ?string $timezone): DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return $fallback;
        }

        try {
            if (! $this->hasExplicitOffset($value)) {
                return new DateTimeImmutable($value, $this->timeZoneMapper->resolve($timezone));
            }

            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function hasExplicitOffset(string $value): bool
    {
        return preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', trim($value)) === 1;
    }
}
