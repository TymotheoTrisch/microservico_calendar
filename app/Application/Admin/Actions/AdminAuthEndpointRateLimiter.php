<?php

namespace App\Application\Admin\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class AdminAuthEndpointRateLimiter
{
    public function hit(Request $request, string $mode): ?int
    {
        $maxAttempts = max(1, (int) config("admin.auth.rate_limits.{$mode}.max_attempts", 20));
        $decaySeconds = max(1, (int) config("admin.auth.rate_limits.{$mode}.decay_seconds", 60));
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
        $identity = match ($mode) {
            'refresh' => (string) $request->bearerToken(),
            'entra' => (string) $request->input('access_token', 'unknown'),
            'operational_token_test' => implode(':', [
                (string) $request->input('credential_id', 'unknown'),
                (string) $request->input('source_system', 'unknown'),
                (string) $request->input('assertion_username', 'unknown'),
            ]),
            default => mb_strtolower(trim((string) $request->input('email', 'unknown'))),
        };

        return sprintf('admin-auth:%s:%s:%s', $mode, $ipHash, hash('sha256', $identity));
    }
}
