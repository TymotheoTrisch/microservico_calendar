<?php

namespace App\Application\Auth\Services;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Auth\DTOs\EntraUserClaims;
use App\Application\Auth\DTOs\OperationalActor;
use App\Application\Auth\DTOs\ServiceLoginResult;
use App\Application\Auth\DTOs\TrustedApplicationContext;
use App\Application\Auth\Exceptions\ServiceLoginException;
use App\Application\Services\AuditTrailService;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\AppEntraUserTokenValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationalAuthTokenService
{
    public function __construct(
        private readonly ServiceLoginService $serviceLogin,
        private readonly AppEntraUserTokenValidator $userTokenValidator,
        private readonly AuthSessionTokenService $sessionTokens,
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly AuditTrailService $auditTrail,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function issue(array $payload, Request $request): ServiceLoginResult
    {
        $grantType = (string) ($payload['grant_type'] ?? '');

        if ($grantType === 'trusted_application') {
            return $this->serviceLogin->login(
                credentialId: (string) $payload['credential_id'],
                clientSecret: (string) $payload['client_secret'],
                sourceSystem: (string) $payload['source_system'],
                request: $request,
            );
        }

        if ($grantType === 'trusted_application_user') {
            return $this->issueTrustedApplicationUser($payload, $request);
        }

        throw new ServiceLoginException(
            errorCode: 'APP_AUTH_GRANT_UNSUPPORTED',
            statusCode: 422,
            message: 'grant_type nao suportado.',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function issueTrustedApplicationUser(array $payload, Request $request): ServiceLoginResult
    {
        $sourceSystem = (string) $payload['source_system'];
        $application = null;
        $claims = null;
        $account = null;

        try {
            $application = $this->serviceLogin->authenticateApplication(
                credentialId: (string) $payload['credential_id'],
                clientSecret: (string) $payload['client_secret'],
                sourceSystem: $sourceSystem,
            );

            $assertion = is_array($payload['user_assertion'] ?? null) ? $payload['user_assertion'] : [];
            $this->validateAssertionShape($assertion);

            $claims = $this->validateUserAssertion((string) $assertion['token']);
            $account = $this->resolveCalendarAccount($claims);
            $profile = $this->profileForOperationalLogin($account);
            $permissions = $this->calendarAccess->permissionsForProfile($profile);
            $scopes = $this->scopesFromPermissions($permissions);
            $operations = $this->operationsFromPermissions($permissions);

            $session = DB::transaction(function () use ($application, $sourceSystem, $permissions, $scopes, $operations, $request, $account, $profile, $claims) {
                $application->credential->forceFill(['last_used_at' => now()])->save();
                $this->linkClaimsToAccountIfEmpty($account, $claims);

                return $this->sessionTokens->issue(new OperationalActor(
                    subjectType: 'calendar_account',
                    subjectId: (string) $account->getAttribute('id'),
                    apiConsumerId: (string) $application->consumer->getAttribute('id'),
                    consumerId: (string) $application->consumer->getAttribute('consumer_id'),
                    calendarAccountId: (string) $account->getAttribute('id'),
                    ownerEmail: (string) $account->getAttribute('owner_email'),
                    sourceSystem: $sourceSystem,
                    authMode: 'trusted_application_user',
                    permissions: $permissions,
                    scopes: $scopes,
                    operations: $operations,
                    actorMetadata: [
                        'consumer_id' => (string) $application->consumer->getAttribute('consumer_id'),
                        'calendar_account_id' => (string) $account->getAttribute('id'),
                        'owner_email' => (string) $account->getAttribute('owner_email'),
                        'display_name' => $account->getAttribute('display_name') !== null ? (string) $account->getAttribute('display_name') : null,
                        'name' => $claims->name,
                        'entra_object_id' => $claims->objectId,
                        'entra_tenant_id' => $claims->tenantId,
                        'calendar_access_profile' => (string) $profile->getAttribute('code'),
                    ],
                ), $request);
            });

            $this->recordAudit(
                operationType: 'trusted_application_user_login_succeeded',
                status: 'success',
                sourceSystem: $sourceSystem,
                entityId: (string) $account->getAttribute('id'),
                request: $request,
                metadata: $this->safeAuditMetadata($application, $claims, $account),
            );

            $this->recordAudit(
                operationType: 'auth_token_issued',
                status: 'success',
                sourceSystem: $sourceSystem,
                entityId: $session->id,
                request: $request,
                metadata: $this->safeAuditMetadata($application, $claims, $account, [
                    'auth_mode' => 'trusted_application_user',
                    'subject_type' => 'calendar_account',
                ]),
            );

            return new ServiceLoginResult(
                token: $session->plainToken,
                expiresAt: $session->expiresAt,
                refreshExpiresAt: $session->refreshExpiresAt,
                authMode: $session->authMode,
                consumerId: (string) $application->consumer->getAttribute('consumer_id'),
                displayName: (string) $application->consumer->getAttribute('display_name'),
                sourceSystem: $sourceSystem,
                permissions: $permissions,
                scopes: $scopes,
                operations: $operations,
                sessionId: $session->id,
                application: [
                    'consumer_id' => (string) $application->consumer->getAttribute('consumer_id'),
                    'display_name' => (string) $application->consumer->getAttribute('display_name'),
                    'source_system' => $sourceSystem,
                ],
                user: [
                    'calendar_account_id' => (string) $account->getAttribute('id'),
                    'email' => (string) $account->getAttribute('owner_email'),
                    'name' => $claims->name,
                    'entra_object_id' => $claims->objectId,
                    'entra_tenant_id' => $claims->tenantId,
                    'calendar_access_profile' => (string) $profile->getAttribute('code'),
                ],
                sessionChainId: $session->sessionChainId,
                absoluteExpiresAt: $session->absoluteExpiresAt,
            );
        } catch (ServiceLoginException $exception) {
            $this->recordAudit(
                operationType: $exception->statusCode === 403 ? 'trusted_application_user_login_denied' : 'trusted_application_user_login_failed',
                status: $exception->statusCode === 403 ? 'denied' : 'failed',
                sourceSystem: $sourceSystem,
                entityId: $account instanceof CalendarAccountModel ? (string) $account->getAttribute('id') : null,
                request: $request,
                errorCode: $exception->errorCode,
                errorMessage: $exception->getMessage(),
                metadata: $this->safeAuditMetadata($application, $claims, $account, [
                    'reason_code' => $exception->errorCode,
                ]),
            );

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $assertion
     */
    private function validateAssertionShape(array $assertion): void
    {
        if (($assertion['provider'] ?? null) !== 'microsoft_entra'
            || ! in_array($assertion['token_type'] ?? null, ['id_token', 'access_token'], true)
            || ! is_string($assertion['token'] ?? null)
            || trim((string) $assertion['token']) === '') {
            throw new ServiceLoginException(
                errorCode: 'APP_AUTH_USER_ASSERTION_INVALID',
                statusCode: 401,
                message: 'Identidade do usuario invalida.',
            );
        }
    }

    private function validateUserAssertion(string $token): EntraUserClaims
    {
        try {
            return $this->userTokenValidator->validate($token);
        } catch (EntraJwtValidationException $exception) {
            throw new ServiceLoginException(
                errorCode: $exception->errorCode,
                statusCode: $exception->errorCode === 'APP_AUTH_ENTRA_UNAVAILABLE' ? 503 : 401,
                message: $exception->errorCode === 'APP_AUTH_ENTRA_UNAVAILABLE'
                    ? 'Provedor de identidade temporariamente indisponivel.'
                    : 'Identidade do usuario invalida.',
            );
        }
    }

    private function resolveCalendarAccount(EntraUserClaims $claims): CalendarAccountModel
    {
        $byObjectId = CalendarAccountModel::query()
            ->where('entra_object_id', $claims->objectId)
            ->where('entra_tenant_id', $claims->tenantId)
            ->first();

        if ($byObjectId instanceof CalendarAccountModel) {
            return $this->ensureAccountCanLogin($byObjectId);
        }

        $byEmail = CalendarAccountModel::query()
            ->whereRaw('LOWER(owner_email) = ?', [mb_strtolower($claims->email)])
            ->first();

        if (! $byEmail instanceof CalendarAccountModel) {
            throw new ServiceLoginException(
                errorCode: 'APP_AUTH_CALENDAR_ACCOUNT_NOT_FOUND',
                statusCode: 403,
                message: 'Conta de calendario nao autorizada para este usuario.',
            );
        }

        $existingObjectId = trim((string) $byEmail->getAttribute('entra_object_id'));
        $existingTenantId = trim((string) $byEmail->getAttribute('entra_tenant_id'));

        if (($existingObjectId !== '' && $existingObjectId !== $claims->objectId)
            || ($existingTenantId !== '' && $existingTenantId !== $claims->tenantId)) {
            throw new ServiceLoginException(
                errorCode: 'APP_AUTH_CALENDAR_ACCOUNT_NOT_FOUND',
                statusCode: 403,
                message: 'Conta de calendario nao autorizada para este usuario.',
            );
        }

        return $this->ensureAccountCanLogin($byEmail);
    }

    private function ensureAccountCanLogin(CalendarAccountModel $account): CalendarAccountModel
    {
        if (! (bool) $account->getAttribute('sync_enabled') || $account->trashed()) {
            throw new ServiceLoginException(
                errorCode: 'APP_AUTH_CALENDAR_ACCOUNT_DISABLED',
                statusCode: 403,
                message: 'Conta de calendario desabilitada para login operacional.',
            );
        }

        return $account;
    }

    private function profileForOperationalLogin(CalendarAccountModel $account): AdminCalendarAccessProfileModel
    {
        $profile = $this->calendarAccess->profileForAccount($account);

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw new ServiceLoginException(
                errorCode: 'APP_AUTH_CALENDAR_PROFILE_MISSING',
                statusCode: 403,
                message: 'Conta de calendario sem perfil de permissao operacional.',
            );
        }

        return $profile;
    }

    private function linkClaimsToAccountIfEmpty(CalendarAccountModel $account, EntraUserClaims $claims): void
    {
        $updates = [];

        if (trim((string) $account->getAttribute('entra_object_id')) === '') {
            $updates['entra_object_id'] = $claims->objectId;
        }

        if (trim((string) $account->getAttribute('entra_tenant_id')) === '') {
            $updates['entra_tenant_id'] = $claims->tenantId;
        }

        if ($updates !== []) {
            $account->forceFill($updates)->save();
        }
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function scopesFromPermissions(array $permissions): array
    {
        $scopes = [];

        if ($this->hasPermissionFragment($permissions, '.read.')) {
            $scopes[] = 'events.read';
            $scopes[] = 'sync.read';
        }

        if ($this->hasPermissionFragment($permissions, '.write.')) {
            $scopes[] = 'events.write';
            $scopes[] = 'sync.admin';
            $scopes[] = 'events.respond';
            $scopes[] = 'events.cancel';
            $scopes[] = 'events.forward';
        }

        return $scopes;
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function operationsFromPermissions(array $permissions): array
    {
        $operations = [];

        if ($this->hasPermissionFragment($permissions, '.read.')) {
            $operations[] = 'events.read';
            $operations[] = 'sync.read';
            $operations[] = 'telemetry.read';
        }

        if ($this->hasPermissionFragment($permissions, '.write.')) {
            array_push(
                $operations,
                'events.create',
                'events.update',
                'events.delete',
                'events.respond',
                'events.cancel',
                'events.forward',
                'sync.full',
                'sync.incremental',
                'sync.range',
                'sync.recover',
                'sync.account.archive',
                'sync.job.reprocess',
            );
        }

        return array_values(array_unique($operations));
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function hasPermissionFragment(array $permissions, string $fragment): bool
    {
        foreach ($permissions as $permission) {
            if (str_contains($permission, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function safeAuditMetadata(
        ?TrustedApplicationContext $application,
        ?EntraUserClaims $claims,
        ?CalendarAccountModel $account,
        array $extra = [],
    ): array {
        return array_merge([
            'grant_type' => 'trusted_application_user',
            'consumer_id' => $application !== null ? (string) $application->consumer->getAttribute('consumer_id') : null,
            'source_system' => $application?->sourceSystem,
            'calendar_account_id' => $account instanceof CalendarAccountModel ? (string) $account->getAttribute('id') : null,
            'owner_email' => $account instanceof CalendarAccountModel ? (string) $account->getAttribute('owner_email') : $claims?->email,
            'entra_object_id' => $claims?->objectId,
            'entra_tenant_id' => $claims?->tenantId,
        ], $extra);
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
            entityType: 'auth_token',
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
}
