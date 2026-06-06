<?php

namespace App\Http\Middleware;

use App\Application\Auth\Exceptions\AppSessionException;
use App\Application\Auth\Services\AuthSessionResolver;
use App\Support\Http\ApiErrorResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAppSession
{
    public function __construct(private readonly AuthSessionResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $context = $this->resolver->resolveFromRequest($request);
        } catch (AppSessionException $exception) {
            return ApiErrorResponse::make(
                request: $request,
                message: $exception->getMessage(),
                errorCode: $exception->errorCode,
                status: $exception->statusCode,
            );
        }

        $request->attributes->set('app_session', $context->session);
        $request->attributes->set('operational_actor', $context->actor);
        $request->attributes->set('authenticated_consumer_model', $context->consumer);

        return $next($request);
    }
}
