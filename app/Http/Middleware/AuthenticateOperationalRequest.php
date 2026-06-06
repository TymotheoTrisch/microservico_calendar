<?php

namespace App\Http\Middleware;

use App\Application\Auth\DTOs\AppSessionContext;
use App\Application\Auth\Exceptions\AppSessionException;
use App\Application\Auth\Services\AuthSessionResolver;
use App\Application\Auth\Services\OperationalActorToAuthenticatedConsumerAdapter;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Support\Context\RequestContextStore;
use App\Support\Http\ApiErrorResponse;
use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateOperationalRequest
{
    public function __construct(
        private readonly AuthSessionResolver $sessionResolver,
        private readonly OperationalActorToAuthenticatedConsumerAdapter $adapter,
        private readonly RequestContextStore $requestContextStore,
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $authorization = trim((string) $request->headers->get('Authorization', ''));

        if ($authorization === '' || ! str_starts_with($authorization, 'Bearer ')) {
            return $this->denyMissingOrMalformed($request);
        }

        if (trim(substr($authorization, 7)) === '') {
            return $this->denyMissingOrMalformed($request);
        }

        try {
            $context = $this->sessionResolver->resolveFromRequest($request);

            return $this->continueWithLocalSession($request, $next, $context);
        } catch (AppSessionException $exception) {
            return ApiErrorResponse::make(
                request: $request,
                message: $exception->getMessage(),
                errorCode: $exception->errorCode,
                status: $exception->statusCode,
            );
        }
    }

    private function continueWithLocalSession(Request $request, Closure $next, AppSessionContext $context): Response
    {
        $actor = $context->actor;
        $sourceSystem = (string) ($actor->sourceSystem ?? 'unknown');
        $sourceMismatch = $this->sourceSystemMismatch($request, $sourceSystem);

        if ($sourceMismatch !== null) {
            return $sourceMismatch;
        }

        $consumer = $this->adapter->fromLocalActor($actor, $context->consumer);

        $this->attachConsumer($request, $consumer);
        $request->attributes->set('app_session', $context->session);
        $request->attributes->set('operational_actor', $actor);
        $request->attributes->set('authenticated_consumer_model', $context->consumer);
        $request->attributes->set('auth_mode', $actor->authMode);
        $request->attributes->set('subject_type', $actor->subjectType);
        $request->attributes->set('actor_calendar_account_id', $actor->calendarAccountId);
        $request->attributes->set('actor_owner_email', $actor->ownerEmail);

        return $next($request);
    }

    private function attachConsumer(Request $request, AuthenticatedConsumer $consumer): void
    {
        $request->attributes->set('authenticated_consumer', $consumer);
        $request->attributes->set('consumer_id', $consumer->consumerId);
        $request->attributes->set('entra_app_id', $consumer->entraAppId);
        $request->attributes->set('source_system', $consumer->sourceSystem);
        $request->attributes->set('consumer_scopes', $consumer->scopes);
        $request->attributes->set('consumer_capabilities', $consumer->capabilities);
        $this->requestContextStore->setSourceSystem($consumer->sourceSystem);
        Log::shareContext($this->requestContextStore->context()->toLogContext());
    }

    private function sourceSystemMismatch(Request $request, string $sourceSystem): ?Response
    {
        $provided = trim((string) $request->headers->get('X-Source-System', ''));

        if ($provided === '' || $provided === $sourceSystem) {
            return null;
        }

        return $this->failureResponder->deny(
            request: $request,
            operationType: 'security.authorization',
            failureType: 'source_system_mismatch',
            message: 'The X-Source-System header does not match the authenticated source_system.',
            errorCode: 'APP_AUTH_SOURCE_SYSTEM_MISMATCH',
            status: 403,
            sourceSystem: $sourceSystem,
            metadata: ['provided_source_system' => $provided],
        );
    }

    private function denyMissingOrMalformed(Request $request): Response
    {
        return $this->failureResponder->deny(
            request: $request,
            operationType: 'security.authentication',
            failureType: 'authorization_missing',
            message: 'Authentication is required for this resource.',
            errorCode: 'INTERNAL_AUTHENTICATION_REQUIRED',
            status: 401,
        );
    }
}
