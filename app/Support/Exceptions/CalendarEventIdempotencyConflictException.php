<?php

namespace App\Support\Exceptions;

use RuntimeException;
use Throwable;

class CalendarEventIdempotencyConflictException extends RuntimeException
{
    public const ERROR_CODE = 'IDEMPOTENCY_KEY_CONFLICT_WITH_DELETED_EVENT';

    public function __construct(
        public readonly string $idempotencyKey,
        public readonly ?string $calendarEventId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            message: 'The idempotency key is already associated with a deleted calendar event.',
            previous: $previous,
        );
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function details(): array
    {
        return [
            'idempotency_key' => [$this->getMessage()],
        ];
    }
}
