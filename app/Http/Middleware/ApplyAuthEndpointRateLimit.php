<?php

namespace App\Http\Middleware;

use App\Application\Auth\Services\AuthEndpointRateLimiter;
use App\Application\Services\AuditTrailService;
use App\Support\Http\ApiErrorResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyAuthEndpointRateLimit
{
    public function __construct(
        private readonly AuthEndpointRateLimiter $limiter,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'login'): Response
    {
        $retryAfter = $this->limiter->hit($request, $mode);

        if ($retryAfter === null) {
            return $next($request);
        }

        $this->auditTrail->record(
            sourceSystem: (string) $request->input('source_system', 'unknown'),
            operationType: 'auth_endpoint_rate_limited',
            entityType: 'auth_endpoint',
            entityId: null,
            status: 'blocked',
            errorCode: 'APP_AUTH_RATE_LIMIT_EXCEEDED',
            errorMessage: 'Limite de autenticacao excedido.',
            metadata: [
                'mode' => $mode,
                'ip' => $request->ip(),
                'request_id' => $request->attributes->get('request_id'),
                'retry_after' => $retryAfter,
            ],
        );

        $response = ApiErrorResponse::make(
            request: $request,
            message: 'Muitas tentativas de autenticacao.',
            errorCode: 'APP_AUTH_RATE_LIMIT_EXCEEDED',
            status: 429,
        );
        $response->headers->set('Retry-After', (string) $retryAfter);

        return $response;
    }
}
