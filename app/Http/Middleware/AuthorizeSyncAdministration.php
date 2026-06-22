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
        return $next($request);
    }
}
