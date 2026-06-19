<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\Support\Auth\AdminBootstrapLoginService;
use App\Application\Admin\Support\Auth\AdminEntraLoginService;
use App\Application\Admin\Support\Auth\AdminPasswordChangeService;
use App\Application\Admin\Support\Auth\AdminSessionService;
use App\Application\Admin\Support\Auth\AdminAuthUserProvisioner;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class AdminAuthTokenService
{
    public function __construct(
        private readonly AdminBootstrapLoginService $bootstrapLogin,
        private readonly AdminEntraLoginService $entraLogin,
        private readonly AdminSessionService $sessions,
        private readonly AdminPasswordChangeService $passwords,
        private readonly AdminAuthUserProvisioner $users,
    ) {
    }

    public function attemptLogin(string $email, string $password, ?Request $request = null): ?array
    {
        $this->assertAuthEnabled();

        return $this->bootstrapLogin->attemptLogin($email, $password, $request);
    }

    public function attemptEntraLogin(string $accessToken, Request $request): ?array
    {
        $this->assertAuthEnabled();

        return $this->entraLogin->attemptLogin($accessToken, $request);
    }

    public function actorFromToken(string $token, ?Request $request = null): ?AdminActor
    {
        $this->assertAuthEnabled();

        return $this->sessions->actorFromToken($token, $request);
    }

    public function refresh(string $token, Request $request): ?array
    {
        $this->assertAuthEnabled();

        return $this->sessions->refresh($token, $request);
    }

    public function revoke(string $token, Request $request): bool
    {
        return $this->sessions->revoke($token, $request);
    }

    public function revokeSessionById(string $sessionId, Request $request): bool
    {
        return $this->sessions->revokeSessionById($sessionId, $request);
    }

    /**
     * @throws ValidationException
     */
    public function changePassword(AdminActor $actor, string $currentPassword, string $newPassword, Request $request): array
    {
        return $this->passwords->changePassword($actor, $currentPassword, $newPassword, $request);
    }

    public function syncDefaultRoles(): int
    {
        return $this->users->syncDefaultRoles();
    }

    public function bootstrapUser(string $email, string $name, ?string $entraObjectId, string $role, ?string $password = null, bool $active = true, bool $mustChangePassword = false): AdminUserModel
    {
        return $this->users->bootstrapUser($email, $name, $entraObjectId, $role, $password, $active, $mustChangePassword);
    }

    public function ensureDefaultRolesExist(): void
    {
        $this->users->ensureDefaultRolesExist();
    }

    private function assertAuthEnabled(): void
    {
        if (! config('admin.auth.enabled', true)) {
            throw new RuntimeException('Admin authentication is disabled by configuration.');
        }
    }
}
