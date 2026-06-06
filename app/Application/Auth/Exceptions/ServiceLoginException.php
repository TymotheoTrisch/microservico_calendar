<?php

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class ServiceLoginException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $statusCode,
        string $message = 'Credenciais de integracao invalidas.',
    ) {
        parent::__construct($message);
    }

    public static function invalid(string $errorCode = 'SERVICE_CREDENTIAL_INVALID'): self
    {
        return new self($errorCode, 401, 'Credenciais de integracao invalidas.');
    }

    public static function denied(string $errorCode, string $message): self
    {
        return new self($errorCode, 403, $message);
    }
}
