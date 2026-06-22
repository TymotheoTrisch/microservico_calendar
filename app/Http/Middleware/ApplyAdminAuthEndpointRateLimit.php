<?php

namespace App\Http\Middleware;

use App\Application\Admin\Actions\AdminAuthEndpointRateLimiter;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Support\Http\AdminApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApplyAdminAuthEndpointRateLimit
{
    public function __construct(
        private readonly AdminAuthEndpointRateLimiter $limiter,
        private readonly AdminSecurityAuditService $audit,
    ) {
    }

    public function handle(Request $request, Closure $next, string $mode = 'login'): Response
    {
        $retryAfter = $this->limiter->hit($request, $mode);

        if ($retryAfter === null) {
            return $next($request);
        }

        $this->audit->record(
            $request,
            'admin_auth_rate_limited',
            'blocked',
            'admin_auth_endpoint',
            null,
            'ADMIN_AUTH_RATE_LIMIT_EXCEEDED',
            'Admin authentication endpoint rate limit exceeded.',
            [
                'mode' => $mode,
                'retry_after' => $retryAfter,
            ],
        );

        $response = AdminApiResponse::error(
            request: $request,
            code: 'admin.auth_rate_limit_exceeded',
            message: 'Muitas tentativas de autenticacao administrativa. Aguarde e tente novamente.',
            status: 429,
            details: ['retry_after' => $retryAfter],
        );
        $response->headers->set('Retry-After', (string) $retryAfter);

        return $response;
    }
}
