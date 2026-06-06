<?php

namespace App\Application\Auth\Services;

use App\Application\Auth\DTOs\AuthSession;
use App\Application\Auth\Exceptions\AppSessionException;
use App\Application\Services\AuditTrailService;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationalSessionRefreshService
{
    public function __construct(
        private readonly AuthSessionTokenService $sessionTokens,
        private readonly OperationalActorRevalidationService $actorRevalidation,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function refresh(Request $request): AuthSession
    {
        $plainToken = $this->bearerToken($request);

        try {
            return DB::transaction(function () use ($plainToken, $request): AuthSession {
                $session = AuthSessionModel::query()
                    ->with('consumer')
                    ->where('token_hash', $this->sessionTokens->hashToken($plainToken))
                    ->lockForUpdate()
                    ->first();

                if (! $session instanceof AuthSessionModel) {
                    throw AppSessionException::invalid('APP_SESSION_TOKEN_INVALID');
                }

                if ($session->revoked_at !== null) {
                    throw AppSessionException::invalid('APP_SESSION_REVOKED');
                }

                $now = CarbonImmutable::now();
                if ($session->absolute_expires_at === null || CarbonImmutable::parse($session->absolute_expires_at)->lessThanOrEqualTo($now)) {
                    throw AppSessionException::invalid('APP_SESSION_ABSOLUTE_EXPIRED');
                }

                if ($session->refresh_expires_at === null || CarbonImmutable::parse($session->refresh_expires_at)->lessThanOrEqualTo($now)) {
                    throw AppSessionException::invalid('APP_SESSION_REFRESH_EXPIRED');
                }

                $consumer = $session->consumer;
                if ($consumer === null) {
                    throw AppSessionException::denied('APP_SESSION_CONSUMER_DISABLED');
                }

                $actor = $this->actorRevalidation->revalidate($session, $consumer);
                $session->forceFill([
                    'revoked_at' => $now,
                    'revoked_reason' => 'refresh',
                    'last_seen_at' => $now,
                ])->save();

                $newSession = $this->sessionTokens->issue(
                    actor: $actor,
                    request: $request,
                    sessionChainId: (string) $session->session_chain_id,
                    parentSessionId: (string) $session->id,
                    absoluteExpiresAt: CarbonImmutable::parse($session->absolute_expires_at),
                );

                $this->auditTrail->record(
                    sourceSystem: $session->source_system !== null ? (string) $session->source_system : 'unknown',
                    operationType: 'app_session_refreshed',
                    entityType: 'auth_session',
                    entityId: (string) $session->id,
                    status: 'success',
                    metadata: [
                        'session_id' => (string) $session->id,
                        'new_session_id' => $newSession->id,
                        'session_chain_id' => $newSession->sessionChainId,
                        'consumer_id' => (string) $consumer->consumer_id,
                        'source_system' => $session->source_system,
                        'auth_mode' => $session->auth_mode,
                        'ip' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'request_id' => $request->attributes->get('request_id'),
                    ],
                );

                return $newSession;
            }, 3);
        } catch (AppSessionException $exception) {
            $this->auditTrail->record(
                sourceSystem: 'unknown',
                operationType: 'app_session_refresh_failed',
                entityType: 'auth_session',
                entityId: null,
                status: $exception->statusCode === 403 ? 'denied' : 'failed',
                errorCode: $exception->errorCode,
                errorMessage: $exception->getMessage(),
                metadata: [
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'request_id' => $request->attributes->get('request_id'),
                ],
            );

            throw $exception;
        }
    }

    private function bearerToken(Request $request): string
    {
        $authorization = trim((string) $request->headers->get('Authorization', ''));

        if ($authorization === '' || ! str_starts_with($authorization, 'Bearer ')) {
            throw AppSessionException::invalid('APP_SESSION_TOKEN_MISSING');
        }

        $token = trim(substr($authorization, 7));

        if ($token === '') {
            throw AppSessionException::invalid('APP_SESSION_TOKEN_INVALID');
        }

        return $token;
    }
}
