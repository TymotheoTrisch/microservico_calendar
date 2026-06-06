<?php

namespace App\Application\Auth\Services;

use App\Application\Auth\DTOs\AppSessionContext;
use App\Application\Auth\DTOs\OperationalActor;
use App\Application\Auth\Exceptions\AppSessionException;
use App\Application\Services\AuditTrailService;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class AuthSessionResolver
{
    public function __construct(
        private readonly AuthSessionTokenService $sessionTokens,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function resolveFromRequest(Request $request): AppSessionContext
    {
        $authorization = trim((string) $request->headers->get('Authorization', ''));

        if ($authorization === '' || ! str_starts_with($authorization, 'Bearer ')) {
            $exception = AppSessionException::invalid('APP_SESSION_TOKEN_MISSING');
            $this->auditValidationFailed($request, $exception);

            throw $exception;
        }

        $token = trim(substr($authorization, 7));
        if ($token === '') {
            $exception = AppSessionException::invalid('APP_SESSION_TOKEN_INVALID');
            $this->auditValidationFailed($request, $exception);

            throw $exception;
        }

        $session = AuthSessionModel::query()
            ->with('consumer')
            ->where('token_hash', $this->sessionTokens->hashToken($token))
            ->first();

        if ($session === null) {
            $exception = AppSessionException::invalid('APP_SESSION_TOKEN_INVALID');
            $this->auditValidationFailed($request, $exception);

            throw $exception;
        }

        if ($session->revoked_at !== null) {
            $exception = AppSessionException::invalid('APP_SESSION_REVOKED');
            $this->auditValidationFailed($request, $exception, $session);

            throw $exception;
        }

        if ($session->absolute_expires_at === null || CarbonImmutable::parse($session->absolute_expires_at)->lessThanOrEqualTo(CarbonImmutable::now())) {
            $exception = AppSessionException::invalid('APP_SESSION_ABSOLUTE_EXPIRED');
            $this->auditValidationFailed($request, $exception, $session);

            throw $exception;
        }

        if ($this->sessionTokens->isExpired($session)) {
            $exception = AppSessionException::invalid('APP_SESSION_EXPIRED');
            $this->auditValidationFailed($request, $exception, $session);

            throw $exception;
        }

        $consumer = $session->consumer;
        if ($consumer === null || ! (bool) $consumer->enabled) {
            $exception = AppSessionException::denied('APP_SESSION_CONSUMER_DISABLED');
            $this->auditValidationFailed($request, $exception, $session);

            throw $exception;
        }

        $this->touchLastSeenWhenStale($session);
        $session->setRelation('consumer', $consumer);
        $metadata = is_array($session->actor_metadata) ? $session->actor_metadata : [];

        return new AppSessionContext(
            session: $session,
            consumer: $consumer,
            actor: new OperationalActor(
                subjectType: (string) $session->subject_type,
                subjectId: $session->subject_id !== null ? (string) $session->subject_id : null,
                apiConsumerId: $session->api_consumer_id !== null ? (string) $session->api_consumer_id : null,
                consumerId: is_string($metadata['consumer_id'] ?? null) ? (string) $metadata['consumer_id'] : (string) $consumer->consumer_id,
                calendarAccountId: $session->calendar_account_id !== null ? (string) $session->calendar_account_id : null,
                ownerEmail: is_string($metadata['owner_email'] ?? null) ? (string) $metadata['owner_email'] : null,
                sourceSystem: $session->source_system !== null ? (string) $session->source_system : null,
                authMode: (string) $session->auth_mode,
                permissions: $session->permissions ?? [],
                scopes: $session->scopes ?? [],
                operations: array_values(array_filter((array) ($metadata['operations'] ?? $session->permissions ?? []), 'is_string')),
                actorMetadata: $metadata,
            ),
        );
    }

    private function touchLastSeenWhenStale(AuthSessionModel $session): void
    {
        $interval = max(0, (int) config('app_auth.last_seen_update_interval_seconds', 300));
        $lastSeenAt = $session->last_seen_at !== null ? CarbonImmutable::parse($session->last_seen_at) : null;

        if ($lastSeenAt !== null && $lastSeenAt->greaterThan(CarbonImmutable::now()->subSeconds($interval))) {
            return;
        }

        $session->forceFill(['last_seen_at' => now()])->save();
    }

    private function auditValidationFailed(Request $request, AppSessionException $exception, ?AuthSessionModel $session = null): void
    {
        $this->auditTrail->record(
            sourceSystem: $session?->source_system !== null ? (string) $session->source_system : 'unknown',
            operationType: 'app_session_validation_failed',
            entityType: 'auth_session',
            entityId: $session?->id !== null ? (string) $session->id : null,
            status: $exception->statusCode === 403 ? 'denied' : 'failed',
            errorCode: $exception->errorCode,
            errorMessage: $exception->getMessage(),
            metadata: [
                'session_id' => $session?->id,
                'consumer_id' => $session?->consumer?->consumer_id,
                'source_system' => $session?->source_system,
                'auth_mode' => $session?->auth_mode,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'reason_code' => $exception->errorCode,
                'request_id' => $request->attributes->get('request_id'),
            ],
        );
    }
}
