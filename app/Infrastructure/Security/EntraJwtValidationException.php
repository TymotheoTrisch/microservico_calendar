<?php

namespace App\Infrastructure\Security;

use RuntimeException;

class EntraJwtValidationException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $failureType,
        public readonly string $errorCode,
        string $message,
        public readonly array $metadata = [],
    ) {
        parent::__construct($message);
    }
}
