<?php

namespace Tests\Unit;

use App\Application\Admin\Actions\AdminAuthEndpointRateLimiter;
use App\Application\Auth\Services\AuthEndpointRateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthEndpointRateLimiterTest extends TestCase
{
    public function test_operational_refresh_rate_limit_key_hashes_bearer_token(): void
    {
        config()->set('app_auth.refresh_rate_limit_per_minute', 10);
        config()->set('app_auth.refresh_rate_limit_decay_seconds', 60);

        $plainToken = 'plain-operational-token-that-must-not-be-used-as-cache-key';
        $request = Request::create('/api/auth/refresh', 'POST', server: [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_AUTHORIZATION' => 'Bearer '.$plainToken,
        ]);
        $expectedKey = sprintf(
            'app-auth:refresh:%s:%s',
            hash('sha256', '203.0.113.10'),
            hash('sha256', $plainToken),
        );
        $rawTokenKey = sprintf('app-auth:refresh:%s:%s', hash('sha256', '203.0.113.10'), $plainToken);

        RateLimiter::clear($expectedKey);
        RateLimiter::clear($rawTokenKey);

        $retryAfter = app(AuthEndpointRateLimiter::class)->hit($request, 'refresh');

        $this->assertNull($retryAfter);
        $this->assertSame(1, RateLimiter::attempts($expectedKey));
        $this->assertSame(0, RateLimiter::attempts($rawTokenKey));
        $this->assertStringNotContainsString($plainToken, $expectedKey);
    }

    public function test_admin_entra_rate_limit_key_hashes_access_token(): void
    {
        config()->set('admin.auth.rate_limits.entra.max_attempts', 10);
        config()->set('admin.auth.rate_limits.entra.decay_seconds', 60);

        $accessToken = 'plain-admin-entra-token-that-must-not-be-used-as-cache-key';
        $request = Request::create('/api/admin/auth/entra-login', 'POST', [
            'access_token' => $accessToken,
        ], server: [
            'REMOTE_ADDR' => '198.51.100.20',
        ]);
        $expectedKey = sprintf(
            'admin-auth:entra:%s:%s',
            hash('sha256', '198.51.100.20'),
            hash('sha256', $accessToken),
        );
        $rawTokenKey = sprintf('admin-auth:entra:%s:%s', hash('sha256', '198.51.100.20'), $accessToken);

        RateLimiter::clear($expectedKey);
        RateLimiter::clear($rawTokenKey);

        $retryAfter = app(AdminAuthEndpointRateLimiter::class)->hit($request, 'entra');

        $this->assertNull($retryAfter);
        $this->assertSame(1, RateLimiter::attempts($expectedKey));
        $this->assertSame(0, RateLimiter::attempts($rawTokenKey));
        $this->assertStringNotContainsString($accessToken, $expectedKey);
    }
}
