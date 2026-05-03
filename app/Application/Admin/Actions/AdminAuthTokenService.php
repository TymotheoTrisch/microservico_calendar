<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class AdminAuthTokenService
{
    public function attemptLogin(string $email, string $password): ?array
    {
        $this->assertAuthConfigured();

        $expectedEmail = (string) config('admin.auth.bootstrap_email');
        $expectedHash = (string) config('admin.auth.bootstrap_password_hash');

        if (! hash_equals(Str::lower($expectedEmail), Str::lower($email))) {
            return null;
        }

        if (! Hash::check($password, $expectedHash)) {
            return null;
        }

        $actor = $this->bootstrapActor($expectedEmail);

        return [
            'token' => $this->issueToken($actor),
            'expires_at' => now()->addMinutes($this->ttlMinutes())->toIso8601String(),
            'user' => $actor->toArray(),
        ];
    }

    public function actorFromToken(string $token): ?AdminActor
    {
        $this->assertAuthConfigured();

        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, null);

        if (! is_string($payload) || ! is_string($signature) || $payload === '' || $signature === '') {
            return null;
        }

        $expected = $this->sign($payload);

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $decoded = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);

        if (! is_array($decoded) || ! isset($decoded['email'], $decoded['roles'], $decoded['exp'])) {
            return null;
        }

        if ((int) $decoded['exp'] < now()->timestamp) {
            return null;
        }

        $roles = is_array($decoded['roles']) ? array_values(array_map('strval', $decoded['roles'])) : [];

        return new AdminActor(
            id: (string) ($decoded['sub'] ?? 'bootstrap-admin'),
            email: (string) $decoded['email'],
            name: (string) ($decoded['name'] ?? config('admin.auth.bootstrap_name', 'Calendar Admin')),
            roles: $roles,
            permissions: AdminPermissionCatalog::permissionsForRoles($roles),
        );
    }

    private function issueToken(AdminActor $actor): string
    {
        $payload = $this->base64UrlEncode(json_encode([
            'sub' => $actor->id,
            'email' => $actor->email,
            'name' => $actor->name,
            'roles' => $actor->roles,
            'iat' => now()->timestamp,
            'exp' => now()->addMinutes($this->ttlMinutes())->timestamp,
        ], JSON_THROW_ON_ERROR));

        return $payload.'.'.$this->sign($payload);
    }

    private function bootstrapActor(string $email): AdminActor
    {
        $roles = array_values(array_map('strval', (array) config('admin.auth.bootstrap_roles', ['platform_admin'])));

        return new AdminActor(
            id: 'bootstrap-admin',
            email: $email,
            name: (string) config('admin.auth.bootstrap_name', 'Calendar Admin'),
            roles: $roles,
            permissions: AdminPermissionCatalog::permissionsForRoles($roles),
        );
    }

    private function assertAuthConfigured(): void
    {
        if (! config('admin.auth.enabled', true)) {
            throw new RuntimeException('Admin authentication is disabled by configuration.');
        }

        foreach (['bootstrap_email', 'bootstrap_password_hash', 'token_secret'] as $key) {
            if (trim((string) config("admin.auth.{$key}")) === '') {
                throw new RuntimeException("Admin authentication is missing {$key}.");
            }
        }
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('admin.auth.token_secret'));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function ttlMinutes(): int
    {
        return max(5, (int) config('admin.auth.token_ttl_minutes', 480));
    }
}
