<?php

namespace App\Http\Middleware;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeInternalOperation
{
    public function __construct(
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next, string $operation): Response
    {
        $consumer = $request->attributes->get('authenticated_consumer');

        if (! $consumer instanceof AuthenticatedConsumer) {
            return $next($request);
        }

        if ($consumer->resourcePolicy->operationAllowed($operation)) {
            $request->attributes->set('consumer_operation', $operation);

            return $next($request);
        }

        return $this->failureResponder->deny(
            request: $request,
            operationType: 'security.authorization',
            failureType: 'operation_forbidden',
            message: 'The authenticated consumer is not allowed to execute this operation.',
            errorCode: 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN',
            status: 403,
            sourceSystem: $consumer->sourceSystem,
            metadata: [
                'consumer_id' => $consumer->consumerId,
                'entra_app_id' => $consumer->entraAppId,
                'operation' => $operation,
            ],
        );
    }
}
