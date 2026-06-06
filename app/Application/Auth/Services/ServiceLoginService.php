<?php

namespace App\Application\Auth\Services;

use App\Application\Auth\DTOs\OperationalActor;
use App\Application\Auth\DTOs\ServiceLoginResult;
use App\Application\Auth\DTOs\TrustedApplicationContext;
use App\Application\Auth\Exceptions\ServiceLoginException;
use App\Application\Services\AuditTrailService;
use App\Infrastructure\Persistence\Models\ApiConsumerCredentialModel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServiceLoginService
{
    public function __construct(
        private readonly ServiceCredentialHasher $credentialHasher,
        private readonly AuthSessionTokenService $sessionTokens,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function login(string $credentialId, string $clientSecret, string $sourceSystem, Request $request): ServiceLoginResult
    {
        $lookupHint = $this->safeLookupHint($credentialId);

        try {
            $application = $this->authenticateApplication($credentialId, $clientSecret, $sourceSystem);
            $credential = $application->credential;
            $consumer = $application->consumer;
            $permissions = $application->permissions;
            $scopes = $application->scopes;

            $session = DB::transaction(function () use ($credential, $consumer, $sourceSystem, $permissions, $scopes, $request) {
                $credential->forceFill(['last_used_at' => now()])->save();

                return $this->sessionTokens->issue(new OperationalActor(
                    subjectType: 'trusted_service',
                    subjectId: (string) $consumer->id,
                    apiConsumerId: (string) $consumer->id,
                    consumerId: (string) $consumer->consumer_id,
                    calendarAccountId: null,
                    ownerEmail: null,
                    sourceSystem: $sourceSystem,
                    authMode: 'trusted_application',
                    permissions: $permissions,
                    scopes: $scopes,
                    operations: $permissions,
                    actorMetadata: [
                        'consumer_id' => (string) $consumer->consumer_id,
                        'display_name' => (string) $consumer->display_name,
                        'credential_hint' => (string) $credential->secret_hint,
                    ],
                ), $request);
            });

            $this->recordAudit(
                operationType: 'service_login_succeeded',
                status: 'success',
                sourceSystem: $sourceSystem,
                entityId: (string) $consumer->consumer_id,
                request: $request,
                metadata: [
                    'lookup_hint' => $lookupHint,
                    'consumer_id' => (string) $consumer->consumer_id,
                    'source_system' => $sourceSystem,
                    'auth_mode' => 'trusted_application',
                ],
            );

            return new ServiceLoginResult(
                token: $session->plainToken,
                expiresAt: $session->expiresAt,
                refreshExpiresAt: $session->refreshExpiresAt,
                authMode: 'trusted_application',
                consumerId: (string) $consumer->consumer_id,
                displayName: (string) $consumer->display_name,
                sourceSystem: $sourceSystem,
                permissions: $permissions,
                scopes: $scopes,
                operations: $permissions,
                sessionId: $session->id,
                sessionChainId: $session->sessionChainId,
                absoluteExpiresAt: $session->absoluteExpiresAt,
            );
        } catch (ServiceLoginException $exception) {
            $operationType = $exception->statusCode === 403 ? 'service_login_denied' : 'service_login_failed';

            $this->recordAudit(
                operationType: $operationType,
                status: $exception->statusCode === 403 ? 'denied' : 'failed',
                sourceSystem: $sourceSystem,
                entityId: null,
                request: $request,
                errorCode: $exception->errorCode,
                errorMessage: $exception->getMessage(),
                metadata: [
                    'lookup_hint' => $this->safeLookupHint($credentialId),
                    'source_system' => $sourceSystem,
                    'reason_code' => $exception->errorCode,
                ],
            );

            throw $exception;
        }
    }

    public function authenticateApplication(string $credentialId, string $clientSecret, string $sourceSystem): TrustedApplicationContext
    {
        /** @var ApiConsumerCredentialModel|null $credential */
        $credential = ApiConsumerCredentialModel::query()
            ->with(['consumer.scopes', 'consumer.operations'])
            ->where('credential_id', $credentialId)
            ->first();

        if ($credential === null) {
            throw ServiceLoginException::invalid();
        }

        if ((string) $credential->status !== 'active' || $credential->revoked_at !== null) {
            throw ServiceLoginException::invalid('SERVICE_CREDENTIAL_REVOKED');
        }

        if ($credential->expires_at !== null && CarbonImmutable::parse($credential->expires_at)->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw ServiceLoginException::invalid('SERVICE_CREDENTIAL_EXPIRED');
        }

        $consumer = $credential->consumer;
        if ($consumer === null) {
            throw ServiceLoginException::invalid();
        }

        if (! (bool) $consumer->enabled) {
            throw ServiceLoginException::denied(
                'SERVICE_CONSUMER_DISABLED',
                'A integracao esta desabilitada para autenticar.',
            );
        }

        if ((string) $consumer->source_system !== $sourceSystem) {
            throw ServiceLoginException::denied(
                'SERVICE_SOURCE_NOT_ALLOWED',
                'O source_system informado nao e permitido para esta integracao.',
            );
        }

        if (! $this->credentialHasher->verify($clientSecret, (string) $credential->secret_hash)) {
            throw ServiceLoginException::invalid();
        }

        $permissions = $consumer->operations->pluck('operation')->map(fn ($value): string => (string) $value)->values()->all();
        $scopes = $consumer->scopes->pluck('scope')->map(fn ($value): string => (string) $value)->values()->all();

        if ($permissions === [] && $scopes === []) {
            throw ServiceLoginException::denied(
                'SERVICE_CONSUMER_NO_PERMISSIONS',
                'A integracao nao possui permissoes para autenticar.',
            );
        }

        return new TrustedApplicationContext($credential, $consumer, $sourceSystem, $permissions, $scopes);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordAudit(
        string $operationType,
        string $status,
        string $sourceSystem,
        ?string $entityId,
        Request $request,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        array $metadata = [],
    ): void {
        $this->auditTrail->record(
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: 'service_login',
            entityId: $entityId,
            status: $status,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            metadata: array_merge($metadata, [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'request_id' => $request->attributes->get('request_id'),
            ]),
        );
    }

    private function safeLookupHint(string $credentialId): string
    {
        $trimmed = trim($credentialId);

        if (mb_strlen($trimmed) <= 10) {
            return str_repeat('*', max(1, mb_strlen($trimmed)));
        }

        return mb_substr($trimmed, 0, 4).'...'.mb_substr($trimmed, -4);
    }
}
