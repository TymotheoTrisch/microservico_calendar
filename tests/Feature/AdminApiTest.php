<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\AdminEntraJwtValidator;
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

    public function test_admin_can_authorize_panel_user_without_local_password_or_outlook_link(): void
    {
        $token = $this->adminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/security/users', [
                'email' => 'entra.only@local',
                'name' => '',
                'password' => '',
                'roles' => ['operations_viewer'],
                'status' => 'active',
                'calendar_account_id' => '',
                'calendar_access_profile' => '',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'entra.only@local')
            ->assertJsonPath('data.name', 'entra.only@local')
            ->assertJsonPath('data.has_local_password', false)
            ->assertJsonPath('data.calendar_account_id', null)
            ->assertJsonPath('data.calendar_access_profile.code', null)
            ->assertJsonPath('data.calendar_access_profile.name', 'Sem perfil de calendario');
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

    public function test_user_manager_cannot_change_roles_or_calendar_scope_without_specific_permissions(): void
    {
        $adminToken = $this->adminToken();
        $this->createRole('user_manager_only', ['admin.security.read', 'admin.users.manage']);

        $managerId = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/security/users', [
                'email' => 'manager-only@local',
                'name' => 'Manager Only',
                'password' => 'manager-password-123',
                'roles' => ['user_manager_only'],
                'status' => 'active',
            ])
            ->assertCreated()
            ->json('data.id');

        $targetId = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/security/users', [
                'email' => 'target-user@local',
                'name' => 'Target User',
                'password' => 'target-password-123',
                'roles' => ['operations_viewer'],
                'status' => 'active',
            ])
            ->assertCreated()
            ->json('data.id');

        $managerToken = (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'manager-only@local',
            'password' => 'manager-password-123',
        ])->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$managerToken)
            ->patchJson("/api/admin/security/users/{$targetId}", ['name' => 'Target Updated'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Target Updated');

        $this->withHeader('Authorization', 'Bearer '.$managerToken)
            ->patchJson("/api/admin/security/users/{$targetId}", ['roles' => ['sync_operator']])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');

        $this->withHeader('Authorization', 'Bearer '.$managerToken)
            ->patchJson("/api/admin/security/users/{$targetId}", ['calendar_access_profile' => 'own_read_only'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');

        $this->assertDatabaseHas('admin_users', [
            'id' => $managerId,
            'email' => 'manager-only@local',
        ]);
    }

    public function test_calendar_account_screen_endpoint_updates_real_user_calendar_access(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('scoped.account@local');

        $userId = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/security/users', [
                'email' => 'scoped-user@local',
                'name' => 'Scoped User',
                'password' => 'scoped-password-123',
                'roles' => ['operations_viewer'],
                'status' => 'active',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}/admin-users/{$userId}/calendar-access", [
                'calendar_access_profile' => 'own_read_write',
                'link_calendar_account' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.user.calendar_account_id', $accountId)
            ->assertJsonPath('data.user.calendar_access_profile.code', 'own_read_write');

        $profileId = DB::table('admin_calendar_access_profiles')->where('code', 'own_read_write')->value('id');
        $this->assertDatabaseHas('admin_users', [
            'id' => $userId,
            'calendar_account_id' => $accountId,
        ]);
        $this->assertDatabaseHas('admin_user_calendar_access', [
            'user_id' => $userId,
            'profile_id' => $profileId,
        ]);

        $scopedToken = (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'scoped-user@local',
            'password' => 'scoped-password-123',
        ])->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$scopedToken)
            ->getJson('/api/admin/calendar-accounts')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $accountId)
            ->assertJsonPath('data.items.0.admin_governance.current_admin.can_write', true);
    }

    public function test_admin_can_inspect_local_session_token_without_exposing_token(): void
    {
        $token = $this->adminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/security/jwt/inspect', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.token_type', 'admin_session')
            ->assertJsonPath('data.admin_user.email', 'admin@local')
            ->assertJsonMissing(['token' => $token]);
    }

    public function test_admin_can_inspect_entra_jwt_claims_without_persisting_token(): void
    {
        $jwt = $this->unsignedJwt([
            'aud' => 'api://calendar-api',
            'iss' => 'https://login.microsoftonline.com/tenant/v2.0',
            'tid' => 'tenant-id',
            'appid' => 'consumer-app-id',
            'scp' => 'events.read sync.read',
            'exp' => now()->addHour()->timestamp,
            'nbf' => now()->subMinute()->timestamp,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->postJson('/api/admin/security/jwt/inspect', ['token' => $jwt])
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.signature_verified', false)
            ->assertJsonPath('data.token_type', 'entra_client_credentials')
            ->assertJsonPath('data.audience', 'api://calendar-api')
            ->assertJsonPath('data.scopes.0', 'events.read')
            ->assertJsonMissing(['token' => $jwt]);
    }

    public function test_entra_login_can_auto_provision_from_enabled_calendar_account_policy(): void
    {
        config()->set('admin.auth.auto_provision_enabled', true);
        config()->set('admin.auth.auto_provision_require_calendar_account', true);
        config()->set('admin.auth.auto_provision_allowed_domains', ['example.com']);
        config()->set('admin.auth.auto_provision_default_role', 'operations_viewer');
        config()->set('admin.auth.auto_provision_default_calendar_profile', 'own_read_only');

        $account = CalendarAccountModel::query()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'source_system' => 'calendar_global',
            'owner_email' => 'outlook.user@example.com',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'outlook-user-provider-id',
            'provider_calendar_id' => 'primary',
            'sync_enabled' => true,
        ]);

        $this->app->instance(AdminEntraJwtValidator::class, new class extends AdminEntraJwtValidator {
            public function __construct()
            {
            }

            public function validate(string $jwt): AdminEntraJwtClaims
            {
                return new AdminEntraJwtClaims(
                    'entra-object-id',
                    'tenant-id',
                    'outlook.user@example.com',
                    'Outlook User',
                    ['aud' => 'api://admin-api'],
                );
            }
        });

        $this->postJson('/api/admin/auth/entra-login', [
            'access_token' => 'valid-admin-token',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'outlook.user@example.com')
            ->assertJsonPath('data.user.roles.0', 'operations_viewer')
            ->assertJsonPath('data.user.calendar_account_id', (string) $account->id);

        $this->assertDatabaseHas('admin_users', [
            'email' => 'outlook.user@example.com',
            'entra_object_id' => 'entra-object-id',
            'status' => 'active',
            'calendar_account_id' => (string) $account->id,
        ]);
        $this->assertDatabaseHas('admin_user_calendar_access', [
            'user_id' => AdminUserModel::query()->where('email', 'outlook.user@example.com')->value('id'),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_user_auto_provisioned',
        ]);
    }

    public function test_entra_auto_provision_requires_calendar_account_when_policy_requires_it(): void
    {
        config()->set('admin.auth.auto_provision_enabled', true);
        config()->set('admin.auth.auto_provision_require_calendar_account', true);
        config()->set('admin.auth.auto_provision_allowed_domains', ['example.com']);

        $this->app->instance(AdminEntraJwtValidator::class, new class extends AdminEntraJwtValidator {
            public function __construct()
            {
            }

            public function validate(string $jwt): AdminEntraJwtClaims
            {
                return new AdminEntraJwtClaims(
                    'entra-missing-account',
                    'tenant-id',
                    'missing.account@example.com',
                    'Missing Account',
                    ['aud' => 'api://admin-api'],
                );
            }
        });

        $this->postJson('/api/admin/auth/entra-login', [
            'access_token' => 'valid-admin-token',
        ])->assertForbidden();

        $this->assertDatabaseMissing('admin_users', [
            'email' => 'missing.account@example.com',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_user_login_denied_no_calendar_account',
            'error_code' => 'ADMIN_ENTRA_AUTO_PROVISION_NO_CALENDAR_ACCOUNT',
        ]);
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

    /**
     * @param  array<int, string>  $permissions
     */
    private function createRole(string $name, array $permissions): string
    {
        $roleId = (string) Str::uuid();
        DB::table('admin_roles')->insert([
            'id' => $roleId,
            'name' => $name,
            'display_name' => $name,
            'description' => 'Role de teste',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissions as $permission) {
            DB::table('admin_role_permissions')->insert([
                'id' => (string) Str::uuid(),
                'role_id' => $roleId,
                'permission' => $permission,
                'created_at' => now(),
            ]);
        }

        return $roleId;
    }

    private function createCalendarAccount(string $ownerEmail): string
    {
        $accountId = (string) Str::uuid();
        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => $ownerEmail,
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'provider_calendar_id' => 'primary',
            'team_code' => 'team-a',
            'team_name' => 'Team A',
            'sector_code' => 'sector-a',
            'sector_name' => 'Sector A',
            'sync_enabled' => true,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $accountId;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function unsignedJwt(array $claims): string
    {
        return $this->base64Url(['alg' => 'none', 'typ' => 'JWT']).'.'.$this->base64Url($claims).'.signature';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function base64Url(array $payload): string
    {
        return rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
