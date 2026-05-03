<?php

namespace App\Http\Middleware;

use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeSyncAdministration
{
    public function __construct(
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $sourceSystem = (string) $request->attributes->get('consumer_id', '');

        if ($sourceSystem !== 'calendar_global') {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.authorization',
                failureType: 'sync_admin_forbidden',
                message: 'The authenticated consumer is not allowed to execute sync administration operations.',
                errorCode: 'INTERNAL_AUTHORIZATION_FORBIDDEN',
                status: 403,
                sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
            );
        }

        return $next($request);
    }
}
