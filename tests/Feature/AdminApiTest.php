<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('admin.auth.enabled', true);
        config()->set('admin.auth.bootstrap_email', 'admin@local');
        config()->set('admin.auth.bootstrap_name', 'Calendar Admin');
        config()->set('admin.auth.bootstrap_password_hash', Hash::make('secret-admin-password'));
        config()->set('admin.auth.token_secret', 'admin-test-token-secret');
        config()->set('admin.auth.token_ttl_minutes', 60);
        config()->set('admin.auth.bootstrap_roles', ['platform_admin']);
    }

    public function test_admin_login_returns_token_and_request_id_meta(): void
    {
        $response = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@local')
            ->assertJsonPath('data.user.permissions.0', 'admin.dashboard.read')
            ->assertJsonStructure([
                'data' => ['token', 'expires_at', 'user' => ['permissions']],
                'meta' => ['request_id'],
            ]);
    }

    public function test_admin_health_requires_authentication(): void
    {
        $this->getJson('/api/admin/health')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'admin.auth_required')
            ->assertJsonStructure(['error' => ['code', 'message', 'details'], 'meta' => ['request_id']]);
    }

    public function test_authenticated_admin_can_read_dashboard(): void
    {
        $token = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.status', 'operational')
            ->assertJsonStructure(['data' => ['metrics'], 'meta' => ['request_id']]);
    }

    public function test_admin_can_create_update_and_reset_local_user(): void
    {
        $token = $this->adminToken();

        $created = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/security/users', [
                'email' => 'operator@local',
                'name' => 'Operator',
                'password' => 'operator-password-123',
                'roles' => ['operations_viewer'],
                'status' => 'active',
                'must_change_password' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'operator@local')
            ->assertJsonPath('data.has_local_password', true)
            ->assertJsonMissingPath('data.password_hash')
            ->json('data.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson("/api/admin/security/users/{$created}", [
                'name' => 'Operator Updated',
                'roles' => ['sync_operator'],
                'must_change_password' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Operator Updated')
            ->assertJsonPath('data.roles.0', 'sync_operator');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/admin/security/users/{$created}/reset-password", [
                'password' => 'operator-password-456',
                'must_change_password' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.must_change_password', true);

        $this->postJson('/api/admin/auth/login', [
            'email' => 'operator@local',
            'password' => 'operator-password-456',
        ])->assertOk();
    }

    public function test_disabled_local_user_cannot_login(): void
    {
        $token = $this->adminToken();
        $userId = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/security/users', [
                'email' => 'disabled@local',
                'name' => 'Disabled',
                'password' => 'disabled-password-123',
                'roles' => ['operations_viewer'],
                'status' => 'disabled',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/admin/security/users/{$userId}/enable")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/admin/security/users/{$userId}/disable")
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled');

        $this->postJson('/api/admin/auth/login', [
            'email' => 'disabled@local',
            'password' => 'disabled-password-123',
        ])->assertUnauthorized();
    }

    public function test_cannot_disable_last_active_platform_admin(): void
    {
        $token = $this->adminToken();
        $adminId = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/auth/me')
            ->json('data.user.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/admin/security/users/{$adminId}/disable")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.user_update_blocked');
    }

    public function test_sessions_can_be_listed_refreshed_and_revoked(): void
    {
        $token = $this->adminToken();

        $refresh = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user']])
            ->json('data.token');

        $sessions = $this->withHeader('Authorization', 'Bearer '.$refresh)
            ->getJson('/api/admin/security/sessions')
            ->assertOk()
            ->json('data.items');
        $current = collect($sessions)->firstWhere('is_current', true);
        $this->assertIsArray($current);
        $sessionId = $current['id'];

        $this->withHeader('Authorization', 'Bearer '.$refresh)
            ->postJson("/api/admin/security/sessions/{$sessionId}/revoke")
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->withHeader('Authorization', 'Bearer '.$refresh)
            ->getJson('/api/admin/dashboard')
            ->assertUnauthorized();
    }

    public function test_roles_are_listed_and_permissions_can_be_updated(): void
    {
        $token = $this->adminToken();
        $roleId = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/security/roles')
            ->assertOk()
            ->json('data.items.0.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson("/api/admin/security/roles/{$roleId}/permissions", [
                'permissions' => ['admin.dashboard.read', 'admin.security.read'],
            ])
            ->assertOk()
            ->assertJsonPath('data.permissions.0', 'admin.dashboard.read');
    }

    public function test_security_actions_are_audited(): void
    {
        $token = $this->adminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/security/users', [
                'email' => 'audited@local',
                'name' => 'Audited',
                'password' => 'audited-password-123',
                'roles' => ['operations_viewer'],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_user_created',
            'entity_type' => 'admin_user',
        ]);
    }

    public function test_login_and_me_return_must_change_password_flag(): void
    {
        $token = $this->adminToken();
        $this->createLocalUser($token, 'must-change@local', 'Must Change', 'OldStrong#123', true);

        $login = $this->postJson('/api/admin/auth/login', [
            'email' => 'must-change@local',
            'password' => 'OldStrong#123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', true);

        $this->withHeader('Authorization', 'Bearer '.$login->json('data.token'))
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', true);
    }

    public function test_must_change_password_user_is_blocked_from_common_admin_routes_but_can_logout(): void
    {
        $token = $this->tokenForMustChangeUser();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/dashboard')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PASSWORD_CHANGE_REQUIRED');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.revoked', true);
    }

    public function test_change_password_rejects_invalid_current_weak_and_same_password(): void
    {
        $token = $this->tokenForMustChangeUser();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'wrong-password',
                'new_password' => 'NewStrong#123',
                'new_password_confirmation' => 'NewStrong#123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.password_change_invalid');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'OldStrong#123',
                'new_password' => 'weak-password',
                'new_password_confirmation' => 'weak-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.password_change_invalid');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'OldStrong#123',
                'new_password' => 'OldStrong#123',
                'new_password_confirmation' => 'OldStrong#123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.password_change_invalid');
    }

    public function test_valid_change_password_clears_flag_updates_hash_audits_and_allows_dashboard(): void
    {
        $token = $this->tokenForMustChangeUser('change-ok@local');
        $user = AdminUserModel::query()->where('email', 'change-ok@local')->firstOrFail();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'OldStrong#123',
                'new_password' => 'NewStrong#456',
                'new_password_confirmation' => 'NewStrong#456',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', false);

        $user->refresh();
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('NewStrong#456', (string) $user->password_hash));
        $this->assertNotNull($user->password_changed_at);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_password_changed',
            'entity_type' => 'admin_user',
            'entity_id' => (string) $user->id,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/dashboard')
            ->assertOk();
    }

    public function test_change_password_revokes_other_sessions_for_same_user(): void
    {
        $this->adminToken();
        $this->createLocalUser($this->adminToken(), 'multi-session@local', 'Multi Session', 'OldStrong#123', true);
        $first = $this->postJson('/api/admin/auth/login', ['email' => 'multi-session@local', 'password' => 'OldStrong#123'])->json('data.token');
        $second = $this->postJson('/api/admin/auth/login', ['email' => 'multi-session@local', 'password' => 'OldStrong#123'])->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$second)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'OldStrong#123',
                'new_password' => 'NewStrong#789',
                'new_password_confirmation' => 'NewStrong#789',
            ])
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$first)
            ->getJson('/api/admin/auth/me')
            ->assertUnauthorized();
    }

    private function adminToken(): string
    {
        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }

    private function tokenForMustChangeUser(string $email = 'must-change@local'): string
    {
        $adminToken = $this->adminToken();
        $this->createLocalUser($adminToken, $email, 'Must Change', 'OldStrong#123', true);

        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => $email,
            'password' => 'OldStrong#123',
        ])->json('data.token');
    }

    private function createLocalUser(string $adminToken, string $email, string $name, string $password, bool $mustChangePassword): string
    {
        return (string) $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/security/users', [
                'email' => $email,
                'name' => $name,
                'password' => $password,
                'roles' => ['platform_admin'],
                'status' => 'active',
                'must_change_password' => $mustChangePassword,
            ])
            ->assertCreated()
            ->json('data.id');
    }
}
