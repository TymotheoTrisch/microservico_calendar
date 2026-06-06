<?php

namespace App\Application\Auth\Services;

use App\Application\Auth\DTOs\AuthSession;
use App\Application\Auth\DTOs\OperationalActor;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuthSessionTokenService
{
    public function __construct(
        private readonly AuthTokenGenerator $tokenGenerator,
        private readonly OperationalPermissionResolver $permissionResolver,
    ) {}

    public function issueForTrustedService(ApiConsumerModel $consumer, ?Request $request = null): AuthSession
    {
        return $this->issue($this->permissionResolver->actorForServiceConsumer($consumer), $request);
    }

    public function issue(
        OperationalActor $actor,
        ?Request $request = null,
        ?string $sessionChainId = null,
        ?string $parentSessionId = null,
        ?CarbonImmutable $absoluteExpiresAt = null,
    ): AuthSession
    {
        $plainToken = $this->tokenGenerator->generate();
        $tokenHash = $this->hashToken($plainToken);
        $issuedAt = CarbonImmutable::now();
        $sessionId = (string) Str::uuid();
        $sessionChainId ??= $sessionId;
        $absoluteExpiresAt ??= $issuedAt->addMinutes($this->absoluteTtlMinutes($actor->authMode));
        $expiresAt = $issuedAt->addMinutes(max(1, (int) config('app_auth.session_ttl_minutes', 480)))->min($absoluteExpiresAt);
        $refreshExpiresAt = $expiresAt
            ->addMinutes(max(0, (int) config('app_auth.refresh_grace_minutes', 15)))
            ->min($absoluteExpiresAt);

        $model = AuthSessionModel::query()->create([
            'id' => $sessionId,
            'token_hash' => $tokenHash,
            'subject_type' => $actor->subjectType,
            'subject_id' => $actor->subjectId,
            'api_consumer_id' => $actor->apiConsumerId,
            'calendar_account_id' => $actor->calendarAccountId,
            'source_system' => $actor->sourceSystem,
            'auth_mode' => $actor->authMode,
            'permissions' => $actor->permissions,
            'scopes' => $actor->scopes,
            'actor_metadata' => [
                ...$actor->actorMetadata,
                'consumer_id' => $actor->consumerId,
                'owner_email' => $actor->ownerEmail,
                'operations' => $actor->operations,
            ],
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'refresh_expires_at' => $refreshExpiresAt,
            'session_chain_id' => $sessionChainId,
            'parent_session_id' => $parentSessionId,
            'absolute_expires_at' => $absoluteExpiresAt,
            'last_seen_at' => $issuedAt,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);

        return new AuthSession(
            id: (string) $model->id,
            plainToken: $plainToken,
            tokenHash: $tokenHash,
            subjectType: (string) $model->subject_type,
            subjectId: $model->subject_id !== null ? (string) $model->subject_id : null,
            apiConsumerId: $model->api_consumer_id !== null ? (string) $model->api_consumer_id : null,
            calendarAccountId: $model->calendar_account_id !== null ? (string) $model->calendar_account_id : null,
            sourceSystem: $model->source_system !== null ? (string) $model->source_system : null,
            authMode: (string) $model->auth_mode,
            issuedAt: CarbonImmutable::parse($model->issued_at),
            expiresAt: CarbonImmutable::parse($model->expires_at),
            refreshExpiresAt: $model->refresh_expires_at !== null ? CarbonImmutable::parse($model->refresh_expires_at) : null,
            sessionChainId: (string) $model->session_chain_id,
            parentSessionId: $model->parent_session_id !== null ? (string) $model->parent_session_id : null,
            absoluteExpiresAt: CarbonImmutable::parse($model->absolute_expires_at),
        );
    }

    public function findActiveByToken(string $plainToken): ?AuthSessionModel
    {
        $session = AuthSessionModel::query()
            ->where('token_hash', $this->hashToken($plainToken))
            ->first();

        if ($session === null
            || $session->revoked_at !== null
            || $this->isExpired($session)
            || $session->absolute_expires_at === null
            || CarbonImmutable::parse($session->absolute_expires_at)->lessThanOrEqualTo(CarbonImmutable::now())) {
            return null;
        }

        return $session;
    }

    public function isExpired(AuthSessionModel $session): bool
    {
        return CarbonImmutable::parse($session->expires_at)->lessThanOrEqualTo(CarbonImmutable::now());
    }

    public function hashToken(string $plainToken): string
    {
        $pepper = (string) config('app_auth.service_secret_pepper', '');

        if ($pepper === '') {
            return hash('sha256', $plainToken);
        }

        return hash_hmac('sha256', $plainToken, $pepper);
    }

    private function absoluteTtlMinutes(string $authMode): int
    {
        return $authMode === 'trusted_application_user'
            ? max(1, (int) config('app_auth.user_session_absolute_ttl_minutes', 480))
            : max(1, (int) config('app_auth.service_session_absolute_ttl_minutes', 1440));
    }
}
