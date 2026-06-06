<?php

namespace App\Support\Utils;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class OperationalDateTimeFormatter
{
    public function format(DateTimeInterface|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return null;
            }

            $value = $this->parseString($value);
        }

        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }

    private function parseString(string $value): DateTimeImmutable
    {
        $timezone = $this->hasExplicitTimezone($value)
            ? null
            : new DateTimeZone((string) config('database.connections.pgsql.timezone', config('app.timezone', 'UTC')));

        return new DateTimeImmutable($value, $timezone);
    }

    private function hasExplicitTimezone(string $value): bool
    {
        return (bool) preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $value);
    }
}
