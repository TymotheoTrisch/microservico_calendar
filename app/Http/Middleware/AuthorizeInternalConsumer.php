<?php

namespace App\Http\Middleware;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeInternalConsumer
{
    public function __construct(
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next, string ...$allowedConsumers): Response
    {
        /** @var AuthenticatedConsumer|null $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        if ($consumer === null || $allowedConsumers === []) {
            return $next($request);
        }

        if (in_array($consumer->sourceSystem, $allowedConsumers, true)) {
            return $next($request);
        }

        return $this->failureResponder->deny(
            request: $request,
            operationType: 'security.authorization',
            failureType: 'consumer_forbidden',
            message: 'The authenticated consumer is not allowed to access this resource.',
            errorCode: 'INTERNAL_AUTHORIZATION_CONSUMER_FORBIDDEN',
            status: 403,
            sourceSystem: $consumer->sourceSystem,
            metadata: ['allowed_consumers' => $allowedConsumers],
        );
    }
}
