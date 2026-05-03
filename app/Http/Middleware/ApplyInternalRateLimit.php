<?php

namespace App\Http\Middleware;

use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyInternalRateLimit
{
    public function __construct(
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $consumerId = (string) $request->attributes->get('consumer_id', 'unknown');
        $response = $this->failureResponder->enforceAuthenticatedRateLimit($request, $consumerId);

        if ($response !== null) {
            return $response;
        }

        return $next($request);
    }
}
