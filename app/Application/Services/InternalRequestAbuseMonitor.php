<?php

namespace App\Application\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class InternalRequestAbuseMonitor
{
    public function registerInvalidAttempt(Request $request, string $failureType): ?int
    {
        $maxAttempts = max(1, (int) config('internal_auth.invalid_rate_limit_per_minute', 30));
        $decaySeconds = max(1, (int) config('internal_auth.invalid_rate_limit_decay_seconds', 60));
        $key = $this->invalidAttemptKey($request, $failureType);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return RateLimiter::availableIn($key);
        }

        RateLimiter::hit($key, $decaySeconds);

        return null;
    }

    public function registerAuthenticatedRequest(Request $request, string $consumerId): ?int
    {
        $maxAttempts = max(1, (int) config('internal_auth.rate_limit_per_minute', 120));
        $decaySeconds = max(1, (int) config('internal_auth.rate_limit_decay_seconds', 60));
        $key = $this->authenticatedRequestKey($request, $consumerId);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return RateLimiter::availableIn($key);
        }

        RateLimiter::hit($key, $decaySeconds);

        return null;
    }

    private function authenticatedRequestKey(Request $request, string $consumerId): string
    {
        return sprintf(
            'internal-authenticated-rate:%s:%s:%s',
            $consumerId,
            strtoupper($request->method()),
            $request->route()?->uri() ?? $request->path(),
        );
    }

    private function invalidAttemptKey(Request $request, string $failureType): string
    {
        return sprintf(
            'internal-invalid-rate:%s:%s:%s:%s',
            sha1((string) ($request->ip() ?? 'unknown')),
            strtoupper($request->method()),
            $request->route()?->uri() ?? $request->path(),
            $failureType,
        );
    }
}
