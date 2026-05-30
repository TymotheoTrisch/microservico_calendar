<?php

namespace App\Application\Admin\Actions;

use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;

final class AdminJwtInspectionService
{
    /**
     * @return array<string, mixed>
     */
    public function inspect(string $token): array
    {
        $token = trim($token);

        if ($token === '') {
            return $this->invalid('TOKEN_EMPTY', 'Token vazio.');
        }

        $session = AdminSessionModel::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($session instanceof AdminSessionModel) {
            return $this->adminSessionResult($session);
        }

        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return $this->invalid('TOKEN_NOT_JWT_OR_ADMIN_SESSION', 'Token nao corresponde a sessao admin local nem a JWT.');
        }

        $header = $this->decodePart($parts[0]);
        $claims = $this->decodePart($parts[1]);

        if (! is_array($header) || ! is_array($claims)) {
            return $this->invalid('JWT_DECODE_FAILED', 'JWT nao pode ser decodificado.');
        }

        $now = time();
        $expiresAt = is_numeric($claims['exp'] ?? null) ? (int) $claims['exp'] : null;
        $notBefore = is_numeric($claims['nbf'] ?? null) ? (int) $claims['nbf'] : null;
        $appid = $this->firstString($claims, ['appid', 'azp', 'client_id']);
        $email = $this->firstString($claims, ['preferred_username', 'email', 'upn']);
        $objectId = $this->firstString($claims, ['oid', 'sub']);
        $audience = $claims['aud'] ?? null;
        $issuer = $this->stringOrNull($claims['iss'] ?? null);

        $consumer = $appid !== null
            ? ApiConsumerModel::query()->where('entra_app_id', $appid)->first()
            : null;

        $adminUser = null;

        if ($objectId !== null || $email !== null) {
            $adminUser = AdminUserModel::query()
                ->where(function ($query) use ($objectId, $email): void {
                    if ($objectId !== null) {
                        $query->orWhere('entra_object_id', $objectId);
                    }

                    if ($email !== null) {
                        $query->orWhere('email', mb_strtolower($email));
                    }
                })
                ->first();
        }

        $isTimeValid = ($expiresAt === null || $expiresAt > $now) && ($notBefore === null || $notBefore <= $now);

        return [
            'valid' => $isTimeValid,
            'validation_level' => 'decoded_unverified',
            'signature_verified' => false,
            'token_type' => $this->jwtType($claims),
            'issuer' => $issuer,
            'audience' => $audience,
            'tenant' => $this->firstString($claims, ['tid', 'tenant_id']),
            'appid' => $appid,
            'azp' => $this->stringOrNull($claims['azp'] ?? null),
            'oid' => $objectId,
            'preferred_username' => $email,
            'roles' => array_values(array_filter((array) ($claims['roles'] ?? []), 'is_string')),
            'scopes' => $this->scopes($claims['scp'] ?? null),
            'exp' => $expiresAt,
            'nbf' => $notBefore,
            'header' => [
                'alg' => $this->stringOrNull($header['alg'] ?? null),
                'typ' => $this->stringOrNull($header['typ'] ?? null),
                'kid' => $this->stringOrNull($header['kid'] ?? null),
            ],
            'consumer' => $consumer instanceof ApiConsumerModel ? [
                'consumer_id' => (string) $consumer->consumer_id,
                'source_system' => (string) $consumer->source_system,
                'enabled' => (bool) $consumer->enabled,
            ] : null,
            'admin_user' => $adminUser instanceof AdminUserModel ? [
                'id' => (string) $adminUser->id,
                'email' => (string) $adminUser->email,
                'status' => (string) $adminUser->status,
            ] : null,
            'warnings' => [
                'JWT decodificado sem validar assinatura. Use apenas para diagnostico de claims.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adminSessionResult(AdminSessionModel $session): array
    {
        $valid = $session->revoked_at === null && $session->expires_at !== null && $session->expires_at->isFuture();

        return [
            'valid' => $valid,
            'validation_level' => 'server_hash_matched',
            'signature_verified' => true,
            'token_type' => 'admin_session',
            'issuer' => 'calendar-admin-local',
            'audience' => 'admin-api',
            'tenant' => null,
            'appid' => null,
            'azp' => null,
            'oid' => $session->user instanceof AdminUserModel ? (string) ($session->user->entra_object_id ?? '') ?: null : null,
            'preferred_username' => $session->user instanceof AdminUserModel ? (string) $session->user->email : null,
            'roles' => [],
            'scopes' => [],
            'exp' => $session->expires_at?->getTimestamp(),
            'nbf' => $session->issued_at?->getTimestamp(),
            'consumer' => null,
            'admin_user' => $session->user instanceof AdminUserModel ? [
                'id' => (string) $session->user->id,
                'email' => (string) $session->user->email,
                'status' => (string) $session->user->status,
            ] : null,
            'warnings' => $valid ? [] : ['Sessao local expirada ou revogada.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function invalid(string $code, string $message): array
    {
        return [
            'valid' => false,
            'validation_level' => 'none',
            'signature_verified' => false,
            'token_type' => 'unknown',
            'error_code' => $code,
            'message' => $message,
            'consumer' => null,
            'admin_user' => null,
            'warnings' => [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodePart(string $value): ?array
    {
        $normalized = strtr($value, '-_', '+/');
        $normalized .= str_repeat('=', (4 - strlen($normalized) % 4) % 4);
        $decoded = base64_decode($normalized, true);

        if ($decoded === false) {
            return null;
        }

        $json = json_decode($decoded, true);

        return is_array($json) ? $json : null;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function jwtType(array $claims): string
    {
        $audience = $claims['aud'] ?? null;

        if ($audience === 'https://graph.microsoft.com' || $audience === '00000003-0000-0000-c000-000000000000') {
            return 'microsoft_graph';
        }

        if (($claims['scp'] ?? null) !== null && (($claims['oid'] ?? null) !== null || ($claims['preferred_username'] ?? null) !== null)) {
            return 'admin_human_sso';
        }

        if (($claims['appid'] ?? null) !== null || ($claims['azp'] ?? null) !== null) {
            return 'entra_client_credentials';
        }

        return 'entra_jwt';
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $keys
     */
    private function firstString(array $values, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return array<int, string>
     */
    private function scopes(mixed $scopeClaim): array
    {
        if (! is_string($scopeClaim) || trim($scopeClaim) === '') {
            return [];
        }

        return preg_split('/\s+/', trim($scopeClaim)) ?: [];
    }
}
