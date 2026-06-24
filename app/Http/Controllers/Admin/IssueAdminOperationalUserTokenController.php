<?php

namespace App\Http\Controllers\Admin;

use App\Application\Auth\Exceptions\ServiceLoginException;
use App\Application\Auth\Services\OperationalAuthTokenService;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\ApiConsumerCredentialModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class IssueAdminOperationalUserTokenController extends Controller
{
    public function __construct(
        private readonly OperationalAuthTokenService $tokens,
        private readonly AdminSecurityAuditService $audit,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->toolIsEnabled()) {
            $this->audit->record(
                $request,
                'admin_operational_token_test_blocked',
                'blocked',
                'operational_token_test',
                null,
                'ADMIN_OPERATIONAL_TOKEN_TEST_DISABLED',
                'Admin operational token test tool is disabled by configuration.',
            );

            return AdminApiResponse::error(
                request: $request,
                code: 'admin.operational_token_test_disabled',
                message: 'A ferramenta administrativa de teste de token operacional esta desabilitada neste ambiente.',
                status: 403,
            );
        }

        $validated = $request->validate([
            'credential_id' => ['required', 'string', 'max:160'],
            'client_secret' => ['required', 'string'],
            'source_system' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_.-]*$/'],
            'user_assertion' => ['required', 'array'],
            'user_assertion.provider' => ['required', 'string', Rule::in(['microsoft_entra'])],
            'user_assertion.token_type' => ['required', 'string', Rule::in(['id_token', 'access_token'])],
            'user_assertion.token' => ['required', 'string'],
            'assertion_username' => ['sometimes', 'nullable', 'string', 'max:190'],
        ]);
        $sourceSystem = $this->sourceSystemForCredential($validated['credential_id'])
            ?? (string) ($validated['source_system'] ?? 'unknown');

        try {
            $result = $this->tokens->issue([
                'grant_type' => 'trusted_application_user',
                'credential_id' => $validated['credential_id'],
                'client_secret' => $validated['client_secret'],
                'source_system' => $sourceSystem,
                'user_assertion' => $validated['user_assertion'],
                'context' => [
                    'purpose' => 'admin_operational_token_test',
                    'admin_request_id' => $request->attributes->get('request_id'),
                ],
            ], $request);
        } catch (ServiceLoginException $exception) {
            $this->audit->record(
                $request,
                'admin_operational_token_test_failed',
                'failed',
                'operational_token_test',
                null,
                $exception->errorCode,
                $exception->getMessage(),
                [
                    'credential_id' => $validated['credential_id'],
                    'source_system' => $sourceSystem,
                    'source_system_input' => $validated['source_system'] ?? null,
                    'assertion_username' => $validated['assertion_username'] ?? null,
                    'user_assertion_provider' => $validated['user_assertion']['provider'] ?? null,
                    'user_assertion_token_type' => $validated['user_assertion']['token_type'] ?? null,
                ],
            );

            return AdminApiResponse::error(
                request: $request,
                code: $exception->errorCode,
                message: $exception->getMessage(),
                status: $exception->statusCode,
            );
        }

        $data = $result->toResponseData();
        $data['assertion_username'] = $validated['assertion_username'] ?? null;
        $data['validated'] = true;
        $data['ttl_seconds'] = max(0, now()->diffInSeconds($result->expiresAt, false));

        $this->audit->record(
            $request,
            'admin_operational_token_test_issued',
            'success',
            'operational_token_session',
            $result->sessionId,
            metadata: [
                'credential_id' => $validated['credential_id'],
                'consumer_id' => $result->consumerId,
                'source_system' => $result->sourceSystem,
                'source_system_input' => $validated['source_system'] ?? null,
                'auth_mode' => $result->authMode,
                'assertion_username' => $validated['assertion_username'] ?? null,
                'user_assertion_provider' => $validated['user_assertion']['provider'] ?? null,
                'user_assertion_token_type' => $validated['user_assertion']['token_type'] ?? null,
                'expires_at' => $data['expires_at'],
                'ttl_seconds' => $data['ttl_seconds'],
            ],
        );

        return AdminApiResponse::data($request, $data);
    }

    private function toolIsEnabled(): bool
    {
        if (! (bool) config('admin.auth.operational_token_test.enabled', false)) {
            return false;
        }

        return ! in_array(app()->environment(), (array) config('admin.auth.operational_token_test.blocked_environments', []), true);
    }

    private function sourceSystemForCredential(string $credentialId): ?string
    {
        /** @var ApiConsumerCredentialModel|null $credential */
        $credential = ApiConsumerCredentialModel::query()
            ->with('consumer')
            ->where('credential_id', $credentialId)
            ->first();

        if ($credential === null || $credential->consumer === null) {
            return null;
        }

        $sourceSystem = trim((string) $credential->consumer->getAttribute('source_system'));

        return $sourceSystem !== '' ? $sourceSystem : null;
    }
}
