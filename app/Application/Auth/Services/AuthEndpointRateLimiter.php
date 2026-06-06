<?php

namespace App\Application\Auth\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthEndpointRateLimiter
{
    public function hit(Request $request, string $mode): ?int
    {
        $maxAttempts = $mode === 'refresh'
            ? max(1, (int) config('app_auth.refresh_rate_limit_per_minute', 60))
            : max(1, (int) config('app_auth.login_rate_limit_per_minute', 20));
        $decaySeconds = $mode === 'refresh'
            ? max(1, (int) config('app_auth.refresh_rate_limit_decay_seconds', 60))
            : max(1, (int) config('app_auth.login_rate_limit_decay_seconds', 60));
        $key = $this->key($request, $mode);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return RateLimiter::availableIn($key);
        }

        RateLimiter::hit($key, $decaySeconds);

        return null;
    }

    private function key(Request $request, string $mode): string
    {
        $ipHash = hash('sha256', (string) ($request->ip() ?? 'unknown'));
        $identity = $mode === 'refresh'
            ? (string) $request->bearerToken()
            : (string) $request->input('credential_id', 'unknown');

        return sprintf('app-auth:%s:%s:%s', $mode, $ipHash, hash('sha256', $identity));
    }
}
