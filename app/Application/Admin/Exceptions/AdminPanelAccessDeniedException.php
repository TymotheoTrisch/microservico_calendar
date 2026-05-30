<?php

namespace App\Application\Admin\Exceptions;

use RuntimeException;

final class AdminPanelAccessDeniedException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 403,
    ) {
        parent::__construct($message);
    }
}
