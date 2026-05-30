<?php

namespace Tests\Feature;

use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class AdminSsoAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('admin.auth.enabled', true);
        config()->set('admin.auth.bootstrap_enabled', true);
        config()->set('admin.auth.bootstrap_email', 'admin@local');
        config()->set('admin.auth.bootstrap_name', 'Calendar Admin');
        config()->set('admin.auth.bootstrap_password_hash', Hash::make('secret-admin-password'));
        config()->set('admin.auth.session_ttl_minutes', 60);
        config()->set('admin.auth.bootstrap_roles', ['platform_admin']);
        config()->set('admin.entra.tenant_id', 'tenant-test');
        config()->set('admin.entra.client_id', 'admin-client-test');
        config()->set('admin.entra.expected_audience', 'admin-client-test');
    }

    public function test_entra_login_valid_creates_persisted_session(): void
    {
        $this->fakeValidEntraToken(email: 'admin@local');

        $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-jwt'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@local')
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['roles', 'permissions']]]);

        $this->assertDatabaseHas('admin_users', ['email' => 'admin@local', 'entra_object_id' => 'oid-admin']);
        $this->assertDatabaseCount('admin_sessions', 1);
        $this->assertSame(64, strlen((string) AdminSessionModel::query()->value('token_hash')));
    }

    public function test_entra_login_invalid_returns_401(): void
    {
        $validator = Mockery::mock(AdminEntraJwtValidator::class);
        $validator->shouldReceive('validate')
            ->once()
            ->andThrow(new EntraJwtValidationException('admin_jwt_invalid_signature', 'ADMIN_ENTRA_JWT_INVALID_SIGNATURE', 'Invalid signature.'));
        $this->app->instance(AdminEntraJwtValidator::class, $validator);

        $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'invalid'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'admin.entra_token_invalid');
    }

    public function test_unregistered_entra_user_returns_403(): void
    {
        $this->fakeValidEntraToken(email: 'other@example.test', objectId: 'oid-other');

        $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-jwt'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.calendar_account_not_authorized');
    }

    public function test_entra_audience_accepts_resource_guid_when_expected_audience_uses_app_id_uri(): void
    {
        $validator = new AdminEntraJwtValidator('tenant-test', 'api://admin-api-resource-id');
        $method = new \ReflectionMethod($validator, 'audienceMatches');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($validator, 'admin-api-resource-id', 'api://admin-api-resource-id'));
        $this->assertTrue($method->invoke($validator, 'api://admin-api-resource-id', 'api://admin-api-resource-id'));
        $this->assertFalse($method->invoke($validator, 'other-resource-id', 'api://admin-api-resource-id'));
    }

    public function test_entra_issuer_accepts_v1_and_v2_issuer_for_configured_tenant(): void
    {
        $validator = new AdminEntraJwtValidator('tenant-test', 'admin-client-test');
        $method = new \ReflectionMethod($validator, 'issuerMatches');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($validator, 'https://login.microsoftonline.com/tenant-test/v2.0', 'tenant-test'));
        $this->assertTrue($method->invoke($validator, 'https://sts.windows.net/tenant-test/', 'tenant-test'));
        $this->assertFalse($method->invoke($validator, 'https://sts.windows.net/other-tenant/', 'tenant-test'));
    }

    public function test_valid_session_accesses_admin_route_and_logout_revokes_it(): void
    {
        $token = $this->bootstrapToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@local');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/auth/me')
            ->assertUnauthorized();
    }

    public function test_expired_session_returns_401(): void
    {
        $token = $this->bootstrapToken();
        AdminSessionModel::query()->update(['expires_at' => now()->subMinute()]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/auth/me')
            ->assertUnauthorized();
    }

    public function test_disabled_admin_cannot_access(): void
    {
        $token = $this->bootstrapToken();
        AdminUserModel::query()->update(['status' => 'disabled', 'disabled_at' => now()]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/auth/me')
            ->assertUnauthorized();
    }

    public function test_security_endpoints_require_security_read_permission(): void
    {
        $token = $this->bootstrapToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/security/users')
            ->assertOk()
            ->assertJsonStructure(['data' => ['items']]);

        config()->set('admin.auth.bootstrap_email', 'limited@local');
        config()->set('admin.auth.bootstrap_roles', ['developer_observer']);
        $limitedToken = (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'limited@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$limitedToken)
            ->getJson('/api/admin/security/users')
            ->assertForbidden();
    }

    private function bootstrapToken(): string
    {
        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }

    private function fakeValidEntraToken(string $email, string $objectId = 'oid-admin'): void
    {
        $validator = Mockery::mock(AdminEntraJwtValidator::class);
        $validator->shouldReceive('validate')
            ->once()
            ->with('valid-admin-jwt')
            ->andReturn(new AdminEntraJwtClaims(
                objectId: $objectId,
                tenantId: 'tenant-test',
                email: $email,
                name: 'Admin User',
                rawClaims: ['oid' => $objectId],
            ));
        $this->app->instance(AdminEntraJwtValidator::class, $validator);
    }
}
