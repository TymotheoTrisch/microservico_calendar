<?php

namespace App\Http\Middleware;

use App\Application\Contracts\InternalConsumerResolverInterface;
use App\Application\Services\InternalRequestSecurityAuditService;
use App\Infrastructure\Security\EntraJwtValidationException;
use App\Support\Exceptions\InternalSecurityConfigurationException;
use App\Support\Context\RequestContextStore;
use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateInternalRequest
{
    public function __construct(
        private readonly InternalConsumerResolverInterface $resolver,
        private readonly RequestContextStore $requestContextStore,
        private readonly InternalSecurityFailureResponder $failureResponder,
        private readonly InternalRequestSecurityAuditService $auditService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $authorization = trim((string) $request->headers->get('Authorization', ''));

        if ($authorization === '') {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.authentication',
                failureType: 'authorization_missing',
                message: 'Authentication is required for this resource.',
                errorCode: 'INTERNAL_AUTHENTICATION_REQUIRED',
                status: 401,
            );
        }

        if (! str_starts_with($authorization, 'Bearer ')) {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.authentication',
                failureType: 'authorization_malformed',
                message: 'The authorization header is malformed.',
                errorCode: 'INTERNAL_AUTHENTICATION_MALFORMED',
                status: 401,
            );
        }

        $token = trim(substr($authorization, 7));

        if ($token === '') {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.authentication',
                failureType: 'authorization_malformed',
                message: 'The authorization header is malformed.',
                errorCode: 'INTERNAL_AUTHENTICATION_MALFORMED',
                status: 401,
            );
        }

        try {
            $consumer = $this->resolver->resolve($token);
        } catch (EntraJwtValidationException $exception) {
            return $this->failureResponder->deny(
                request: $request,
                operationType: $exception->failureType,
                failureType: $exception->failureType,
                message: $exception->getMessage(),
                errorCode: $exception->errorCode,
                status: 401,
                metadata: $exception->metadata,
            );
        } catch (InternalSecurityConfigurationException) {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.configuration',
                failureType: 'security_configuration_invalid',
                message: 'The internal security configuration is invalid for this resource.',
                errorCode: 'INTERNAL_SECURITY_CONFIGURATION_ERROR',
                status: 503,
                metadata: ['reason' => 'consumer_resolution_failed'],
                countAgainstInvalidLimiter: false,
            );
        }

        if ($consumer === null) {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.authentication',
                failureType: 'jwt_consumer_not_mapped',
                message: 'The bearer token application is not mapped to an internal consumer.',
                errorCode: 'ENTRA_JWT_CONSUMER_NOT_MAPPED',
                status: 401,
            );
        }

        $request->attributes->set('authenticated_consumer', $consumer);
        $request->attributes->set('consumer_id', $consumer->consumerId);
        $request->attributes->set('entra_app_id', $consumer->entraAppId);
        $request->attributes->set('source_system', $consumer->sourceSystem);
        $request->attributes->set('consumer_scopes', $consumer->scopes);
        $request->attributes->set('consumer_capabilities', $consumer->capabilities);
        $this->requestContextStore->setSourceSystem($consumer->sourceSystem);
        Log::shareContext($this->requestContextStore->context()->toLogContext());
        $this->auditService->record(
            request: $request,
            operationType: 'jwt_validated',
            status: 'success',
            errorCode: 'JWT_VALIDATED',
            message: 'The Entra ID bearer token was validated.',
            sourceSystem: $consumer->sourceSystem,
            metadata: ['consumer_id' => $consumer->consumerId, 'entra_app_id' => $consumer->entraAppId],
        );

        return $next($request);
    }
}
