<?php

namespace App\Application\Auth\Services;

class AuthTokenGenerator
{
    public function generate(?int $bytes = null): string
    {
        $length = max(32, $bytes ?? (int) config('app_auth.token_bytes', 48));

        return bin2hex(random_bytes($length));
    }
}
