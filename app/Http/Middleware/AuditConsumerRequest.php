<?php

namespace App\Http\Middleware;

use App\Application\Services\ConsumerSecurityAuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditConsumerRequest
{
    public function __construct(
        private readonly ConsumerSecurityAuditService $auditService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (Throwable $throwable) {
            $this->auditService->recordException($request, $throwable);

            throw $throwable;
        }

        $this->auditService->recordOutcome($request, $response);

        return $response;
    }
}
