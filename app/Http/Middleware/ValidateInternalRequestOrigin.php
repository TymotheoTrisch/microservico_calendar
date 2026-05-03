<?php

namespace App\Http\Middleware;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class ValidateInternalRequestOrigin
{
    public function __construct(
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        /** @var AuthenticatedConsumer|null $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        if ($consumer === null) {
            return $next($request);
        }

        if ($consumer->allowedIps === [] && $consumer->allowedCidrs === []) {
            return $next($request);
        }

        $ipAddress = $request->ip() ?? '';
        $allowedOrigins = array_merge($consumer->allowedIps, $consumer->allowedCidrs);

        if ($ipAddress !== '' && IpUtils::checkIp($ipAddress, $allowedOrigins)) {
            return $next($request);
        }

        return $this->failureResponder->deny(
            request: $request,
            operationType: 'security.authorization',
            failureType: 'consumer_origin_forbidden',
            message: 'The authenticated consumer is not allowed to access this resource.',
            errorCode: 'INTERNAL_AUTHORIZATION_CONSUMER_FORBIDDEN',
            status: 403,
            sourceSystem: $consumer->sourceSystem,
            metadata: ['reason' => 'origin_not_allowlisted'],
        );
    }
}
