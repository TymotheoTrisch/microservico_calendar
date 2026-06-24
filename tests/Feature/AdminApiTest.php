<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use App\Support\Http\AdminSessionCookie;
use Symfony\Component\HttpFoundation\Cookie;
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

    public function test_admin_login_uses_http_only_cookie_without_exposing_token_by_default(): void
    {
        config()->set('admin.auth.expose_token_in_response', false);

        $response = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@local')
            ->assertJsonMissingPath('data.token')
            ->assertCookie(AdminSessionCookie::name());

        $cookie = $this->adminSessionCookieFrom($response->headers->getCookies());

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertFalse($cookie->isSecure());
        $this->assertSame('/api/admin', $cookie->getPath());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertDatabaseHas('admin_sessions', [
            'token_hash' => hash('sha256', $cookie->getValue()),
            'revoked_at' => null,
        ]);

        $this->withCredentials()
            ->withUnencryptedCookie(AdminSessionCookie::name(), $cookie->getValue())
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.status', 'operational');
    }

    public function test_admin_authorization_header_is_rejected_when_disabled(): void
    {
        config()->set('admin.auth.allow_authorization_header', false);
        config()->set('admin.auth.expose_token_in_response', true);

        $session = app(AdminAuthTokenService::class)->attemptLogin('admin@local', 'secret-admin-password', request());
        $this->assertIsArray($session);

        $this->withHeader('Authorization', 'Bearer '.$session['token'])
            ->getJson('/api/admin/dashboard')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'admin.auth_required');
    }

    public function test_admin_logout_revokes_session_and_clears_cookie(): void
    {
        config()->set('admin.auth.expose_token_in_response', false);

        $login = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->assertOk();

        $cookie = $this->adminSessionCookieFrom($login->headers->getCookies());

        $this->withCredentials()
            ->withUnencryptedCookie(AdminSessionCookie::name(), $cookie->getValue())
            ->postJson('/api/admin/auth/logout')
            ->assertOk()
            ->assertCookieExpired(AdminSessionCookie::name());

        $this->withCredentials()
            ->withUnencryptedCookie(AdminSessionCookie::name(), $cookie->getValue())
            ->getJson('/api/admin/dashboard')
            ->assertUnauthorized();
    }

    public function test_admin_health_requires_authentication(): void
    {
        $this->getJson('/api/admin/health')
            ->assertUnauthorized()
            ->assertHeader('Cache-Control')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
            ->assertJsonPath('error.code', 'admin.auth_required')
            ->assertJsonStructure(['error' => ['code', 'message', 'details'], 'meta' => ['request_id']]);
    }

    public function test_authenticated_admin_can_read_dashboard(): void
    {
        $token = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.status', 'operational')
            ->assertJsonStructure(['data' => ['metrics'], 'meta' => ['request_id']]);
    }

    public function test_non_bootstrap_local_user_cannot_login(): void
    {
        $this->createTechnicalLocalUser('operator@local', 'Operator', 'operator-password-123', ['platform_admin']);

        $this->postJson('/api/admin/auth/login', [
            'email' => 'operator@local',
            'password' => 'operator-password-123',
        ])->assertUnauthorized();
    }

    public function test_entra_login_ignores_legacy_local_admin_user_and_uses_calendar_account(): void
    {
        $accountId = $this->createCalendarAccount('tymotheo.oliveira@secullum.com.br');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id'),
        ]);
        $this->createTechnicalLocalUser('tymotheo.oliveira@secullum.com.br', 'Legacy Disabled', 'legacy-password-123', ['platform_admin'], 'disabled');

        $this->fakeEntraToken('tymotheo.oliveira@secullum.com.br', 'entra-oid-tym');

        $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'tymotheo.oliveira@secullum.com.br')
            ->assertJsonPath('data.user.roles.0', 'calendar_account')
            ->assertJsonPath('data.user.calendar_account_id', $accountId);
    }

    public function test_panel_enabled_calendar_account_receives_admin_navigation_permissions(): void
    {
        $accountId = $this->createCalendarAccount('panel.enabled@example.test');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id'),
        ]);

        $this->fakeEntraToken('panel.enabled@example.test', 'panel-enabled-oid');
        $token = $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->json('data.token');

        $permissions = $this->withAdminSession($token)
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->json('data.user.permissions');

        $this->assertContains('admin.security.read', $permissions);
        $this->assertContains('admin.calendar_access.manage', $permissions);
        $this->assertContains('admin.sessions.manage', $permissions);
        $this->assertContains('admin.tokens.manage', $permissions);
        $this->assertContains('admin.consumers.manage', $permissions);
        $this->assertNotContains('admin.sync.execute', $permissions);
    }

    public function test_entra_calendar_account_session_uses_claim_name_in_auth_me(): void
    {
        $email = 'filipe.baldi@secullum.com.br';
        $accountId = $this->createCalendarAccount($email);
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id'),
        ]);
        $this->fakeEntraToken($email, 'filipe-baldi-oid', 'Filipe Baldi');

        $token = $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->assertJsonPath('data.user.email', $email)
            ->assertJsonPath('data.user.name', 'Filipe Baldi')
            ->json('data.token');

        $this->assertSame('Filipe Baldi', DB::table('calendar_accounts')->where('id', $accountId)->value('display_name'));

        $this->withAdminSession($token)
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $email)
            ->assertJsonPath('data.user.name', 'Filipe Baldi');
    }

    public function test_security_users_routes_are_not_exposed(): void
    {
        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/security/users')
            ->assertNotFound();
    }

    public function test_sessions_can_be_listed_refreshed_and_revoked(): void
    {
        config()->set('admin.auth.session_refresh_rotation_window_minutes', 600);
        $token = $this->adminToken();

        $refresh = $this->withAdminSession($token)
            ->postJson('/api/admin/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user']])
            ->json('data.token');

        $sessions = $this->withAdminSession($refresh)
            ->getJson('/api/admin/security/sessions')
            ->assertOk()
            ->json('data.items');
        $current = collect($sessions)->firstWhere('is_current', true);
        $this->assertIsArray($current);
        $sessionId = $current['id'];

        $this->withAdminSession($refresh)
            ->postJson("/api/admin/security/sessions/{$sessionId}/revoke")
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->withAdminSession($refresh)
            ->getJson('/api/admin/dashboard')
            ->assertUnauthorized();
    }

    public function test_admin_refresh_keeps_current_session_when_it_is_not_near_expiration(): void
    {
        config()->set('admin.auth.session_refresh_rotation_window_minutes', 15);
        $token = $this->adminToken();
        $sessionId = DB::table('admin_sessions')->whereNull('revoked_at')->value('id');

        $refresh = $this->withAdminSession($token)
            ->postJson('/api/admin/auth/refresh')
            ->assertOk()
            ->assertJsonPath('data.token', '')
            ->assertJsonPath('data.user.email', 'admin@local')
            ->json('data.expires_at');

        $this->assertIsString($refresh);
        $this->assertSame(1, DB::table('admin_sessions')->whereNull('revoked_at')->count());
        $this->assertDatabaseHas('admin_sessions', [
            'id' => $sessionId,
            'revoked_at' => null,
        ]);

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk();
    }

    public function test_admin_login_records_forwarded_client_ip(): void
    {
        $token = (string) $this
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.10',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'admin.example.test',
            ])
            ->postJson('/api/admin/auth/login', [
                'email' => 'admin@local',
                'password' => 'secret-admin-password',
            ])
            ->assertOk()
            ->json('data.token');

        $this->assertNotSame('', $token);
        $this->assertDatabaseHas('admin_sessions', [
            'ip_address' => '203.0.113.10',
        ]);
    }

    public function test_admin_sessions_can_be_paginated_and_filtered_by_status(): void
    {
        $token = $this->adminToken();
        $userId = DB::table('admin_users')->where('email', 'admin@local')->value('id');

        DB::table('admin_sessions')->insert([
            [
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'auth_mode' => 'local_bootstrap',
                'token_hash' => hash('sha256', 'revoked-session'),
                'issued_at' => now()->subHours(3),
                'expires_at' => now()->addHour(),
                'revoked_at' => now()->subHour(),
                'last_seen_at' => now()->subHours(2),
                'ip_address' => '198.51.100.10',
                'user_agent' => 'revoked test agent',
                'created_at' => now()->subHours(3),
                'updated_at' => now()->subHour(),
            ],
            [
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'auth_mode' => 'local_bootstrap',
                'token_hash' => hash('sha256', 'expired-session'),
                'issued_at' => now()->subHours(5),
                'expires_at' => now()->subHour(),
                'revoked_at' => null,
                'last_seen_at' => now()->subHours(4),
                'ip_address' => '198.51.100.11',
                'user_agent' => 'expired test agent',
                'created_at' => now()->subHours(5),
                'updated_at' => now()->subHours(4),
            ],
        ]);

        $this->withAdminSession($token)
            ->getJson('/api/admin/security/sessions?per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonCount(1, 'data.items');

        $this->withAdminSession($token)
            ->getJson('/api/admin/security/sessions?status=revoked')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.ip_address', '198.51.100.10');

        $this->withAdminSession($token)
            ->getJson('/api/admin/security/sessions?status=expired')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.ip_address', '198.51.100.11');
    }

    public function test_entra_calendar_account_sessions_are_listed_by_outlook_account_and_replaced_on_new_login(): void
    {
        $email = 'filipe.baldi@secullum.com.br';
        $accountId = $this->createCalendarAccount($email);
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id'),
        ]);
        $this->fakeEntraToken($email, 'filipe-baldi-oid');

        $firstToken = $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->assertJsonPath('data.user.email', $email)
            ->json('data.token');

        $secondToken = $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->assertJsonPath('data.user.email', $email)
            ->json('data.token');

        $this->assertSame(1, DB::table('admin_sessions')
            ->where('auth_mode', 'entra_calendar_account')
            ->where('calendar_account_id', $accountId)
            ->whereNull('revoked_at')
            ->count());

        $this->withAdminSession($firstToken)
            ->getJson('/api/admin/auth/me')
            ->assertUnauthorized();

        $sessions = $this->withAdminSession($secondToken)
            ->getJson('/api/admin/security/sessions')
            ->assertOk()
            ->json('data.items');
        $current = collect($sessions)->firstWhere('is_current', true);

        $this->assertIsArray($current);
        $this->assertSame($email, $current['user_email']);
        $this->assertSame($accountId, $current['calendar_account_id']);
        $this->assertSame('entra_calendar_account', $current['auth_mode']);

        $this->withAdminSession($secondToken)
            ->postJson('/api/admin/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->assertSame(0, DB::table('admin_sessions')
            ->where('auth_mode', 'entra_calendar_account')
            ->where('calendar_account_id', $accountId)
            ->whereNull('revoked_at')
            ->count());
    }

    public function test_roles_are_listed_and_permissions_can_be_updated(): void
    {
        $token = $this->adminToken();
        $roles = $this->withAdminSession($token)
            ->getJson('/api/admin/security/roles')
            ->assertOk()
            ->json('data.items');
        $roleId = collect($roles)->firstWhere('name', 'platform_admin')['id'];

        $this->withAdminSession($token)
            ->patchJson("/api/admin/security/roles/{$roleId}/permissions", [
                'permissions' => ['admin.dashboard.read', 'admin.security.read'],
            ])
            ->assertOk()
            ->assertJsonPath('data.permissions.0', 'admin.dashboard.read');
    }

    public function test_custom_role_permissions_are_not_reset_by_new_login(): void
    {
        $token = $this->adminToken();
        $roleId = DB::table('admin_roles')->where('name', 'platform_admin')->value('id');

        $this->withAdminSession($token)
            ->patchJson("/api/admin/security/roles/{$roleId}/permissions", [
                'permissions' => ['admin.dashboard.read', 'admin.security.read'],
            ])
            ->assertOk();

        $nextToken = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->assertOk()->json('data.token');

        $permissions = $this->withAdminSession($nextToken)
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->json('data.user.permissions');

        $this->assertSame(['admin.dashboard.read', 'admin.security.read'], $permissions);
    }

    public function test_admin_login_rate_limit_returns_retry_after(): void
    {
        config()->set('admin.auth.rate_limits.login.max_attempts', 1);
        config()->set('admin.auth.rate_limits.login.decay_seconds', 60);

        $payload = [
            'email' => 'limited-admin@local',
            'password' => 'wrong-password',
        ];

        $this->postJson('/api/admin/auth/login', $payload)
            ->assertUnauthorized();

        $this->postJson('/api/admin/auth/login', $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'admin.auth_rate_limit_exceeded');
    }

    public function test_admin_last_seen_at_does_not_update_inside_configured_interval(): void
    {
        config()->set('admin.auth.last_seen_write_interval_seconds', 300);
        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/auth/me')
            ->assertOk();

        $previous = DB::table('admin_sessions')->whereNull('revoked_at')->value('last_seen_at');
        $this->assertNotNull($previous);

        $this->withAdminSession($token)
            ->getJson('/api/admin/auth/me')
            ->assertOk();

        $this->assertSame($previous, DB::table('admin_sessions')->whereNull('revoked_at')->value('last_seen_at'));
    }

    public function test_panel_enabled_calendar_account_can_access_security_and_consumer_read_surfaces(): void
    {
        $accountId = $this->createCalendarAccount('scoped.viewer@example.test');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id'),
        ]);
        $this->fakeEntraToken('scoped.viewer@example.test', 'scoped-viewer-oid');
        $token = $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->json('data.token');

        $this->withAdminSession($token)
            ->getJson('/api/admin/security/roles')
            ->assertOk();

        $this->withAdminSession($token)
            ->getJson('/api/admin/security/sessions')
            ->assertOk();

        $this->withAdminSession($token)
            ->getJson('/api/admin/consumers')
            ->assertOk();
    }

    public function test_calendar_account_registration_updates_only_selected_account(): void
    {
        $adminToken = $this->adminToken();
        $accountA = $this->createCalendarAccount('scoped.account.a@local');
        $accountB = $this->createCalendarAccount('scoped.account.b@local');

        $profileId = DB::table('admin_calendar_access_profiles')->where('code', 'own_read_write')->value('id');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountA}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
                'calendar_access_profile' => 'own_read_write',
                'panel_access_notes' => 'Teste por conta',
            ])
            ->assertOk()
            ->assertJsonPath('data.message', 'Apenas esta conta foi atualizada.')
            ->assertJsonPath('data.account.id', $accountA)
            ->assertJsonPath('data.account.calendar_access_profile.code', 'own_read_write');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountA,
            'panel_access_enabled' => true,
            'calendar_access_profile_id' => $profileId,
        ]);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountB,
            'panel_access_enabled' => false,
            'calendar_access_profile_id' => null,
        ]);

        $items = $this->withAdminSession($adminToken)
            ->getJson('/api/admin/calendar-accounts')
            ->assertOk()
            ->json('data.items');

        $updated = collect($items)->firstWhere('id', $accountA);
        $unchanged = collect($items)->firstWhere('id', $accountB);
        $this->assertSame('own_read_write', $updated['calendar_access_profile']['code']);
        $this->assertNull($unchanged['calendar_access_profile']['code']);
    }

    public function test_calendar_account_registration_can_be_updated_without_running_sync(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('registration.account@local');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => false,
                'panel_access_enabled' => true,
                'calendar_access_profile' => 'own_write_team_read',
                'panel_access_notes' => 'Acesso ajustado fora do sync.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.id', $accountId)
            ->assertJsonPath('data.account.sync_enabled', false)
            ->assertJsonPath('data.account.panel_access_enabled', true)
            ->assertJsonPath('data.account.panel_access_status', 'active')
            ->assertJsonPath('data.account.panel_access_notes', 'Acesso ajustado fora do sync.')
            ->assertJsonPath('data.account.calendar_access_profile.code', 'own_write_team_read');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'sync_enabled' => false,
            'panel_access_enabled' => true,
            'panel_access_notes' => 'Acesso ajustado fora do sync.',
        ]);

        $this->assertDatabaseMissing('sync_jobs', [
            'calendar_account_id' => $accountId,
        ]);
    }

    public function test_calendar_account_registration_reactivation_clears_invalid_graph_state_and_requires_full_resync(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('reactivate.invalid.account@local');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'sync_enabled' => false,
            'requires_resync' => false,
            'checkpoint_status' => 'invalid_account',
            'sync_mode' => 'sync_incremental_account',
            'last_sync_error_code' => 'GRAPH_INVALID_ACCOUNT',
            'last_sync_error_message' => 'Microsoft Graph reported that this account is invalid or mailbox-disabled.',
            'updated_at' => now(),
        ]);

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => false,
                'calendar_access_profile' => 'own_read_only',
                'panel_access_notes' => 'Conta validada e reativada.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.sync_enabled', true)
            ->assertJsonPath('data.account.requires_resync', true)
            ->assertJsonPath('data.account.checkpoint_status', 'reset')
            ->assertJsonPath('data.account.sync_mode', 'sync_full_account')
            ->assertJsonPath('data.account.last_sync_error_code', null);

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'sync_enabled' => true,
            'requires_resync' => true,
            'checkpoint_status' => 'reset',
            'sync_mode' => 'sync_full_account',
            'last_sync_error_code' => null,
            'last_sync_error_message' => null,
        ]);
    }

    public function test_calendar_account_registration_can_be_updated_by_owner_email_and_provider_calendar_id(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('reference.account@local');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'provider_calendar_id' => 'microsoft-calendar-reference-123',
            'updated_at' => now(),
        ]);

        $this->withAdminSession($adminToken)
            ->patchJson('/api/admin/calendar-accounts/'.rawurlencode('reference.account@local'), [
                'sync_enabled' => false,
                'panel_access_enabled' => true,
                'calendar_access_profile' => 'own_read_write',
                'panel_access_notes' => 'Atualizado por email.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.id', $accountId)
            ->assertJsonPath('data.account.sync_enabled', false)
            ->assertJsonPath('data.account.calendar_access_profile.code', 'own_read_write');

        $this->withAdminSession($adminToken)
            ->patchJson('/api/admin/calendar-accounts/microsoft-calendar-reference-123', [
                'sync_enabled' => true,
                'panel_access_enabled' => false,
                'calendar_access_profile' => 'global_read_write',
                'panel_access_notes' => 'Atualizado por id Microsoft.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.id', $accountId)
            ->assertJsonPath('data.account.sync_enabled', true)
            ->assertJsonPath('data.account.panel_access_enabled', false)
            ->assertJsonPath('data.account.panel_access_status', 'disabled')
            ->assertJsonPath('data.account.calendar_access_profile.code', 'global_read_write');
    }

    public function test_calendar_account_registration_rejects_technical_roles_as_calendar_profile(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('reject.role.profile@local');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
                'calendar_access_profile' => 'platform_admin',
            ])
            ->assertUnprocessable();

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
                'calendar_access_profile' => 'platform_admin_all',
            ])
            ->assertUnprocessable();
    }

    public function test_calendar_account_registration_accepts_calendar_profile_and_keeps_profile_when_only_login_changes(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('login.only.change@local');
        $profileId = DB::table('admin_calendar_access_profiles')->where('code', 'own_write_team_read')->value('id');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
                'calendar_access_profile' => 'own_write_team_read',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.calendar_access_profile.code', 'own_write_team_read');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => false,
                'calendar_access_profile' => 'own_write_team_read',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.panel_access_enabled', false)
            ->assertJsonPath('data.account.panel_access_status', 'disabled')
            ->assertJsonPath('data.account.calendar_access_profile.code', 'own_write_team_read');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'panel_access_enabled' => false,
            'calendar_access_profile_id' => $profileId,
        ]);
    }

    public function test_calendar_access_profiles_endpoint_excludes_platform_admin_and_labels_team_read_profile(): void
    {
        $profiles = $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/security/calendar-access-profiles')
            ->assertOk()
            ->assertJsonFragment([
                'code' => 'own_write_team_read',
                'name' => 'Propria escrita + equipe leitura',
            ])
            ->json('data.items');

        $this->assertFalse(collect($profiles)->contains('code', 'platform_admin'));
        $this->assertFalse(collect($profiles)->contains('code', 'platform_admin_all'));
    }

    public function test_admin_can_update_calendar_access_profile_metadata_and_scope_flags(): void
    {
        $adminToken = $this->adminToken();
        $profileId = (string) DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/security/calendar-access-profiles/{$profileId}", [
                'code' => 'own_read_only_custom',
                'name' => 'Leitura propria ajustada',
                'description' => 'Perfil ajustado pelo painel.',
                'can_read_own' => true,
                'can_write_own' => false,
                'can_read_team' => true,
                'can_write_team' => false,
                'can_read_sector' => false,
                'can_write_sector' => false,
                'can_read_all' => false,
                'can_write_all' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.profile.code', 'own_read_only_custom')
            ->assertJsonPath('data.profile.name', 'Leitura propria ajustada')
            ->assertJsonPath('data.profile.can_read_team', true)
            ->assertJsonPath('data.profile.can_write_team', false)
            ->assertJsonFragment(['calendar.events.read.team']);

        $this->assertDatabaseHas('admin_calendar_access_profiles', [
            'id' => $profileId,
            'code' => 'own_read_only_custom',
            'name' => 'Leitura propria ajustada',
            'description' => 'Perfil ajustado pelo painel.',
            'can_read_team' => true,
            'can_write_team' => false,
        ]);
    }

    public function test_admin_can_create_calendar_access_profile(): void
    {
        $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/security/calendar-access-profiles', [
                'code' => 'custom_team_read',
                'name' => 'Equipe leitura customizada',
                'description' => 'Perfil criado pelo painel.',
                'enabled' => true,
                'can_read_own' => true,
                'can_write_own' => false,
                'can_read_team' => true,
                'can_write_team' => false,
                'can_read_sector' => false,
                'can_write_sector' => false,
                'can_read_all' => false,
                'can_write_all' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.profile.code', 'custom_team_read')
            ->assertJsonPath('data.profile.enabled', true)
            ->assertJsonPath('data.profile.accounts_count', 0);

        $this->assertDatabaseHas('admin_calendar_access_profiles', [
            'code' => 'custom_team_read',
            'name' => 'Equipe leitura customizada',
            'disabled_at' => null,
        ]);
    }

    public function test_admin_can_disable_unused_calendar_access_profile(): void
    {
        $adminToken = $this->adminToken();
        $profileId = (string) Str::uuid();

        DB::table('admin_calendar_access_profiles')->insert([
            'id' => $profileId,
            'code' => 'unused_profile',
            'name' => 'Perfil sem uso',
            'description' => 'Pode ser desativado.',
            'can_read_own' => true,
            'can_write_own' => false,
            'can_read_team' => false,
            'can_write_team' => false,
            'can_read_sector' => false,
            'can_write_sector' => false,
            'can_read_all' => false,
            'can_write_all' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/security/calendar-access-profiles/{$profileId}", [
                'code' => 'unused_profile',
                'name' => 'Perfil sem uso',
                'description' => 'Pode ser desativado.',
                'enabled' => false,
                'can_read_own' => true,
                'can_write_own' => false,
                'can_read_team' => false,
                'can_write_team' => false,
                'can_read_sector' => false,
                'can_write_sector' => false,
                'can_read_all' => false,
                'can_write_all' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.profile.enabled', false);

        $this->assertNotNull(DB::table('admin_calendar_access_profiles')->where('id', $profileId)->value('disabled_at'));
    }

    public function test_admin_cannot_disable_calendar_access_profile_in_use(): void
    {
        $adminToken = $this->adminToken();
        $profileId = (string) DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id');
        $accountId = $this->createCalendarAccount('profile.in.use@example.test');

        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'calendar_access_profile_id' => $profileId,
        ]);

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/security/calendar-access-profiles/{$profileId}", [
                'code' => 'own_read_only',
                'name' => 'Leitura propria',
                'description' => 'Perfil em uso.',
                'enabled' => false,
                'can_read_own' => true,
                'can_write_own' => false,
                'can_read_team' => false,
                'can_write_team' => false,
                'can_read_sector' => false,
                'can_write_sector' => false,
                'can_read_all' => false,
                'can_write_all' => false,
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('admin_calendar_access_profiles', [
            'id' => $profileId,
            'disabled_at' => null,
        ]);
    }

    public function test_disabled_calendar_access_profile_cannot_be_assigned_to_account(): void
    {
        $adminToken = $this->adminToken();
        $profileId = (string) Str::uuid();
        $accountId = $this->createCalendarAccount('disabled.profile.assignment@example.test');

        DB::table('admin_calendar_access_profiles')->insert([
            'id' => $profileId,
            'code' => 'disabled_profile',
            'name' => 'Perfil desativado',
            'description' => 'Nao pode ser atribuido.',
            'disabled_at' => now(),
            'can_read_own' => true,
            'can_write_own' => false,
            'can_read_team' => false,
            'can_write_team' => false,
            'can_read_sector' => false,
            'can_write_sector' => false,
            'can_read_all' => false,
            'can_write_all' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'calendar_access_profile' => 'disabled_profile',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'admin.calendar_access_profile_not_found');
    }

    public function test_calendar_account_registration_requires_calendar_profile(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('missing.profile@local');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
            ])
            ->assertUnprocessable();
    }

    public function test_calendar_profile_change_does_not_change_local_bootstrap_role(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('profile.no.role.change@local');

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
                'calendar_access_profile' => 'own_read_only',
            ])
            ->assertOk();

        $this->withAdminSession($adminToken)
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.roles.0', 'platform_admin');
    }

    public function test_calendar_account_registration_change_revokes_active_account_sessions(): void
    {
        $adminToken = $this->adminToken();
        $accountId = $this->createCalendarAccount('session.account@example.test');
        $profileId = DB::table('admin_calendar_access_profiles')->where('code', 'own_read_write')->value('id');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => $profileId,
        ]);

        $this->fakeEntraToken('session.account@example.test', 'session-account-oid');
        $token = $this->postJson('/api/admin/auth/entra-login', ['access_token' => 'valid-admin-token'])
            ->assertOk()
            ->json('data.token');

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk();

        $this->withAdminSession($adminToken)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => false,
                'panel_access_status' => 'disabled',
                'calendar_access_profile' => 'own_read_only',
            ])
            ->assertOk()
            ->assertJsonPath('data.revoked_sessions', 1);

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertUnauthorized();

        $this->withAdminSession($token)
            ->postJson('/api/admin/auth/refresh')
            ->assertUnauthorized();

        $this->withAdminSession($adminToken)
            ->getJson('/api/admin/calendar-accounts')
            ->assertOk();
    }

    public function test_admin_can_inspect_local_session_token_without_exposing_token(): void
    {
        $token = $this->adminToken();

        $this->withAdminSession($token)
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

        $this->withAdminSession($this->adminToken())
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
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id'),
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
            ->assertJsonPath('data.user.roles.0', 'calendar_account')
            ->assertJsonPath('data.user.calendar_account_id', (string) $account->id);

        $this->assertDatabaseMissing('admin_users', [
            'email' => 'outlook.user@example.com',
        ]);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => (string) $account->id,
            'entra_object_id' => 'entra-object-id',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_entra_login_success',
            'entity_type' => 'calendar_account',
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
            'operation_type' => 'admin_entra_login_blocked',
            'error_code' => 'CALENDAR_ACCOUNT_NOT_FOUND',
        ]);
    }

    public function test_security_and_governance_actions_are_audited(): void
    {
        $token = $this->adminToken();
        $accountId = $this->createCalendarAccount('audited@local');

        $this->withAdminSession($token)
            ->patchJson("/api/admin/calendar-accounts/{$accountId}", [
                'sync_enabled' => true,
                'panel_access_enabled' => true,
                'panel_access_status' => 'active',
                'calendar_access_profile' => 'own_read_only',
            ])
            ->assertOk();

        $roleId = DB::table('admin_roles')->where('name', 'operations_viewer')->value('id');

        $this->withAdminSession($token)
            ->getJson("/api/admin/security/roles/{$roleId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'operations_viewer');

        $this->withAdminSession($token)
            ->getJson('/api/admin/consumers')
            ->assertOk()
            ->assertJsonStructure(['data' => ['items']]);

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_calendar_account_access_updated',
            'entity_type' => 'calendar_account',
        ]);
    }

    public function test_bootstrap_login_normalizes_must_change_password_flag_to_false(): void
    {
        $login = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', false);

        DB::table('admin_users')
            ->where('email', 'admin@local')
            ->update(['must_change_password' => true, 'password_hash' => Hash::make('secret-admin-password')]);

        $login = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', false);

        $this->withAdminSession((string) $login->json('data.token'))
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', false);
    }

    public function test_bootstrap_login_remains_operational_even_if_must_change_flag_was_set_manually(): void
    {
        $token = $this->tokenForMustChangeBootstrap();

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk();

        $this->withAdminSession($token)
            ->postJson('/api/admin/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.revoked', true);
    }

    public function test_change_password_rejects_invalid_current_weak_and_same_password(): void
    {
        $token = $this->tokenForMustChangeBootstrap();

        $this->withAdminSession($token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'wrong-password',
                'new_password' => 'NewStrong#123',
                'new_password_confirmation' => 'NewStrong#123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.password_change_invalid');

        $this->withAdminSession($token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'secret-admin-password',
                'new_password' => 'weak-password',
                'new_password_confirmation' => 'weak-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.password_change_invalid');

        $this->withAdminSession($token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'secret-admin-password',
                'new_password' => 'secret-admin-password',
                'new_password_confirmation' => 'secret-admin-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.password_change_invalid');
    }

    public function test_valid_change_password_clears_flag_updates_hash_audits_and_allows_dashboard(): void
    {
        $token = $this->tokenForMustChangeBootstrap();
        $user = AdminUserModel::query()->where('email', 'admin@local')->firstOrFail();

        $this->withAdminSession($token)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'secret-admin-password',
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

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk();
    }

    public function test_change_password_revokes_other_sessions_for_same_user(): void
    {
        $this->adminToken();
        $this->markBootstrapMustChange();
        $first = $this->postJson('/api/admin/auth/login', ['email' => 'admin@local', 'password' => 'secret-admin-password'])->json('data.token');
        $second = $this->postJson('/api/admin/auth/login', ['email' => 'admin@local', 'password' => 'secret-admin-password'])->json('data.token');

        $this->withAdminSession($second)
            ->postJson('/api/admin/auth/change-password', [
                'current_password' => 'secret-admin-password',
                'new_password' => 'NewStrong#789',
                'new_password_confirmation' => 'NewStrong#789',
            ])
            ->assertOk();

        $this->withAdminSession($first)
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

    /**
     * @param  array<int, Cookie>  $cookies
     */
    private function adminSessionCookieFrom(array $cookies): Cookie
    {
        foreach ($cookies as $cookie) {
            if ($cookie->getName() === AdminSessionCookie::name()) {
                return $cookie;
            }
        }

        $this->fail('Admin session cookie was not present in response.');
    }

    private function tokenForMustChangeBootstrap(): string
    {
        $this->markBootstrapMustChange();

        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }

    private function markBootstrapMustChange(): void
    {
        $this->adminToken();

        DB::table('admin_users')
            ->where('email', 'admin@local')
            ->update([
                'must_change_password' => true,
                'password_hash' => Hash::make('secret-admin-password'),
                'password_changed_at' => now(),
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ]);
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function createTechnicalLocalUser(string $email, string $name, string $password, array $roles, string $status = 'active'): string
    {
        app(AdminAuthTokenService::class)->ensureDefaultRolesExist();

        $userId = (string) Str::uuid();
        DB::table('admin_users')->insert([
            'id' => $userId,
            'email' => $email,
            'name' => $name,
            'status' => $status,
            'password_hash' => Hash::make($password),
            'must_change_password' => false,
            'password_changed_at' => now(),
            'disabled_at' => $status === 'active' ? null : now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleIds = DB::table('admin_roles')->whereIn('name', $roles)->pluck('id', 'name');

        foreach ($roles as $role) {
            DB::table('admin_user_roles')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'role_id' => $roleIds[$role],
                'created_at' => now(),
            ]);
        }

        return $userId;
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

    private function fakeEntraToken(string $email, string $objectId, ?string $name = null): void
    {
        $this->app->instance(AdminEntraJwtValidator::class, new class($email, $objectId, $name) extends AdminEntraJwtValidator {
            public function __construct(private readonly string $email, private readonly string $objectId, private readonly ?string $name)
            {
            }

            public function validate(string $jwt): AdminEntraJwtClaims
            {
                return new AdminEntraJwtClaims(
                    $this->objectId,
                    'tenant-id',
                    $this->email,
                    $this->name ?? $this->email,
                    ['aud' => 'api://admin-api'],
                );
            }
        });
        $this->app->forgetInstance(AdminAuthTokenService::class);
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
