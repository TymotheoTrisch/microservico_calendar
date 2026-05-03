<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
}
