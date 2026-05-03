<?php

namespace App\Http\Middleware;

use App\Support\Context\RequestContextFactory;
use App\Support\Context\RequestContextStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class SetRequestContext
{
    public function __construct(
        private readonly RequestContextFactory $requestContextFactory,
        private readonly RequestContextStore $requestContextStore,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $context = $this->requestContextFactory->make(
            $request->headers->get('X-Request-Id'),
            $request->headers->get('X-Correlation-Id'),
        );

        $this->requestContextStore->set($context);
        $request->attributes->set('request_id', $context->requestId);
        $request->attributes->set('correlation_id', $context->correlationId);
        $request->attributes->set('source_system', $context->sourceSystem);
        Log::shareContext($context->toLogContext());

        $response = $next($request);
        $currentContext = $this->requestContextStore->context();

        $response->headers->set('X-Request-Id', $currentContext->requestId);
        $response->headers->set('X-Correlation-Id', $currentContext->correlationId);

        return $response;
    }
}
