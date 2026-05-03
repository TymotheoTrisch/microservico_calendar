<?php

namespace App\Http\Middleware;

use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeInternalScope
{
    public function __construct(
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next, string $requiredScope): Response
    {
        /** @var array<int, string> $consumerScopes */
        $consumerScopes = (array) $request->attributes->get('consumer_scopes', []);

        if (in_array('*', $consumerScopes, true) || in_array($requiredScope, $consumerScopes, true)) {
            return $next($request);
        }

        return $this->failureResponder->deny(
            request: $request,
            operationType: 'security.authorization',
            failureType: 'scope_required',
            message: 'The authenticated consumer does not have the required scope for this operation.',
            errorCode: 'INTERNAL_AUTHORIZATION_SCOPE_REQUIRED',
            status: 403,
            sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
            metadata: ['required_scope' => $requiredScope],
        );
    }
}
