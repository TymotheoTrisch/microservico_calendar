<?php

namespace App\Http\Controllers\Auth;

use App\Application\Auth\Exceptions\AppSessionException;
use App\Application\Auth\Services\OperationalSessionRefreshService;
use App\Application\Services\AuditTrailService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use App\Support\Http\ApiErrorResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppSessionController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        /** @var AuthSessionModel $session */
        $session = $request->attributes->get('app_session');
        $consumer = $session->consumer;
        $calendarAccount = $session->calendarAccount;
        $metadata = is_array($session->actor_metadata) ? $session->actor_metadata : [];
        $ownerEmail = is_string($metadata['owner_email'] ?? null)
            ? (string) $metadata['owner_email']
            : ($calendarAccount?->owner_email !== null ? (string) $calendarAccount->owner_email : null);
        $displayName = is_string($metadata['display_name'] ?? null)
            ? (string) $metadata['display_name']
            : ($calendarAccount?->display_name !== null ? (string) $calendarAccount->display_name : null);
        $userName = is_string($metadata['name'] ?? null) ? (string) $metadata['name'] : $displayName;
        $calendarAccountId = $session->calendar_account_id !== null ? (string) $session->calendar_account_id : null;
        $isCalendarAccountSession = (string) $session->subject_type === 'calendar_account';

        return response()->json([
            'success' => true,
            'data' => [
                'auth_mode' => (string) $session->auth_mode,
                'subject_type' => (string) $session->subject_type,
                'calendar_account_id' => $calendarAccountId,
                'owner_email' => $ownerEmail,
                'display_name' => $displayName,
                'source_system' => $session->source_system,
                'consumer' => [
                    'consumer_id' => $consumer?->consumer_id,
                    'display_name' => $consumer?->display_name,
                    'enabled' => (bool) $consumer?->enabled,
                ],
                'user' => $isCalendarAccountSession ? [
                    'calendar_account_id' => $calendarAccountId,
                    'email' => $ownerEmail,
                    'display_name' => $displayName,
                    'name' => $userName,
                    'entra_object_id' => is_string($metadata['entra_object_id'] ?? null) ? (string) $metadata['entra_object_id'] : null,
                    'entra_tenant_id' => is_string($metadata['entra_tenant_id'] ?? null) ? (string) $metadata['entra_tenant_id'] : null,
                    'calendar_access_profile' => is_string($metadata['calendar_access_profile'] ?? null)
                        ? (string) $metadata['calendar_access_profile']
                        : null,
                ] : null,
                'permissions' => $session->permissions ?? [],
                'scopes' => $session->scopes ?? [],
                'operations' => is_array($metadata['operations'] ?? null)
                    ? $metadata['operations']
                    : ($session->permissions ?? []),
                'session' => [
                    'issued_at' => $session->issued_at?->utc()->toIso8601String(),
                    'expires_at' => $session->expires_at?->utc()->toIso8601String(),
                    'refresh_expires_at' => $session->refresh_expires_at?->utc()->toIso8601String(),
                    'absolute_expires_at' => $session->absolute_expires_at?->utc()->toIso8601String(),
                    'session_chain_id' => $session->session_chain_id,
                    'last_seen_at' => $session->last_seen_at?->utc()->toIso8601String(),
                ],
            ],
        ]);
    }

    public function logout(Request $request, AuditTrailService $auditTrail): JsonResponse
    {
        /** @var AuthSessionModel $session */
        $session = $request->attributes->get('app_session');
        $consumer = $session->consumer;

        $session->forceFill([
            'revoked_at' => now(),
            'revoked_reason' => 'logout',
        ])->save();

        $this->audit($auditTrail, $request, 'app_session_logout', 'success', $session, $consumer?->consumer_id);

        return response()->json([
            'success' => true,
            'data' => [
                'revoked' => true,
            ],
        ]);
    }

    public function refresh(Request $request, OperationalSessionRefreshService $refresh): JsonResponse
    {
        try {
            $newSession = $refresh->refresh($request);
        } catch (AppSessionException $exception) {
            return ApiErrorResponse::make(
                request: $request,
                message: $exception->getMessage(),
                errorCode: $exception->errorCode,
                status: $exception->statusCode,
            );
        }

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $newSession->plainToken,
                'token_type' => 'Bearer',
                'expires_at' => $newSession->expiresAt->utc()->toIso8601String(),
                'refresh_expires_at' => $newSession->refreshExpiresAt?->utc()->toIso8601String(),
                'absolute_expires_at' => $newSession->absoluteExpiresAt->utc()->toIso8601String(),
                'session_chain_id' => $newSession->sessionChainId,
                'auth_mode' => $newSession->authMode,
                'source_system' => $newSession->sourceSystem,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(AuditTrailService $auditTrail, Request $request, string $operationType, string $status, AuthSessionModel $session, ?string $consumerId, array $metadata = []): void
    {
        $auditTrail->record(
            sourceSystem: $session->source_system !== null ? (string) $session->source_system : 'unknown',
            operationType: $operationType,
            entityType: 'auth_session',
            entityId: (string) $session->id,
            status: $status,
            metadata: array_merge([
                'session_id' => (string) $session->id,
                'consumer_id' => $consumerId,
                'source_system' => $session->source_system,
                'auth_mode' => $session->auth_mode,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'request_id' => $request->attributes->get('request_id'),
            ], $metadata),
        );
    }
}
