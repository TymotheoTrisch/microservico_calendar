<?php

namespace App\Application\Admin\Support\Auth;

use App\Application\Admin\Actions\AdminSecurityAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class AdminBootstrapLoginService
{
    public function __construct(
        private readonly AdminSecurityAuditService $audit,
        private readonly AdminAuthUserProvisioner $users,
        private readonly AdminSessionService $sessions,
    ) {
    }

    public function attemptLogin(string $email, string $password, ?Request $request = null): ?array
    {
        $normalizedEmail = mb_strtolower(trim($email));

        if (! (bool) config('admin.auth.bootstrap_enabled', true)) {
            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', null, 'ADMIN_BOOTSTRAP_DISABLED', 'Bootstrap admin login is disabled.', ['email' => $normalizedEmail]);

            return null;
        }

        $this->assertBootstrapConfigured();

        $expectedEmail = (string) config('admin.auth.bootstrap_email');
        $expectedHash = (string) config('admin.auth.bootstrap_password_hash');

        if (! hash_equals(Str::lower($expectedEmail), Str::lower($email)) || ! Hash::check($password, $expectedHash)) {
            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', null, 'ADMIN_INVALID_CREDENTIALS', 'Invalid bootstrap credentials.', ['email' => $normalizedEmail]);

            return null;
        }

        $user = $this->users->ensureBootstrapUser($expectedEmail, (string) config('admin.auth.bootstrap_name', 'Calendar Admin'));
        if (trim((string) $user->password_hash) === '') {
            $user->forceFill([
                'password_hash' => $expectedHash,
                'password_changed_at' => now(),
                'must_change_password' => false,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();
            $user = $user->fresh(['roles.permissions']);
        }

        $session = $this->sessions->issue($user, $request);
        $this->auditIfRequest($request, 'admin_login_success', 'success', 'admin_user', $user->id, metadata: ['email' => $user->email, 'auth_mode' => 'bootstrap']);

        return $session;
    }

    private function assertBootstrapConfigured(): void
    {
        foreach (['bootstrap_email', 'bootstrap_password_hash'] as $key) {
            if (trim((string) config("admin.auth.{$key}")) === '') {
                throw new RuntimeException("Admin bootstrap authentication is missing {$key}.");
            }
        }
    }

    private function auditIfRequest(?Request $request, string $operation, string $status, ?string $entityType = null, ?string $entityId = null, ?string $errorCode = null, ?string $errorMessage = null, array $metadata = []): void
    {
        if ($request !== null) {
            $this->audit->record($request, $operation, $status, $entityType, $entityId, $errorCode, $errorMessage, $metadata);
        }
    }
}
