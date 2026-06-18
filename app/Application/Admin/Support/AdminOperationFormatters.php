<?php

namespace App\Application\Admin\Support;

use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeInterface;

final readonly class AdminOperationFormatters
{
    public function __construct(
        private OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    public function date(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }

    public function eventDate(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format(DateTimeInterface::ATOM) : null;
    }
}
