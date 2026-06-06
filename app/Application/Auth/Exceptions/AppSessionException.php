<?php

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class AppSessionException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $statusCode,
        string $message = 'Sessao invalida ou expirada.',
    ) {
        parent::__construct($message);
    }

    public static function invalid(string $errorCode = 'APP_SESSION_TOKEN_INVALID'): self
    {
        return new self($errorCode, 401, 'Sessao invalida ou expirada.');
    }

    public static function denied(string $errorCode = 'APP_SESSION_CONSUMER_DISABLED'): self
    {
        return new self($errorCode, 403, 'Acesso negado.');
    }
}
