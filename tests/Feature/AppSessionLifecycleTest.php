<?php

namespace Tests\Feature;

use App\Application\Auth\DTOs\AuthSession;
use App\Application\Auth\DTOs\OperationalActor;
use App\Application\Auth\Services\OperationalSessionRefreshService;
use App\Application\Auth\Services\AuthSessionTokenService;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class AppSessionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_with_valid_token_returns_session(): void
    {
        $token = $this->login();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.auth_mode', 'trusted_application')
            ->assertJsonPath('data.subject_type', 'trusted_service')
            ->assertJsonPath('data.source_system', 'home_office')
            ->assertJsonPath('data.consumer.consumer_id', 'home_office')
            ->assertJsonPath('data.consumer.enabled', true);
    }

    public function test_me_without_token_returns_401(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_MISSING');
    }

    public function test_me_with_invalid_token_returns_401(): void
    {
        $this->withToken('invalid-token')
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_me_with_revoked_token_returns_401(): void
    {
        $token = $this->login();
        AuthSessionModel::query()->firstOrFail()->forceFill([
            'revoked_at' => now(),
            'revoked_reason' => 'test',
        ])->save();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');
    }

    public function test_me_with_expired_token_returns_401(): void
    {
        $token = $this->login();
        AuthSessionModel::query()->firstOrFail()->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_EXPIRED');
    }

    public function test_logout_revokes_current_session(): void
    {
        $token = $this->login();

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->assertDatabaseHas('auth_sessions', [
            'revoked_reason' => 'logout',
        ]);
    }

    public function test_token_after_logout_does_not_work(): void
    {
        $token = $this->login();
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');
    }

    public function test_refresh_returns_new_token(): void
    {
        $token = $this->login();

        $response = $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.auth_mode', 'trusted_application')
            ->assertJsonPath('data.source_system', 'home_office');

        $this->assertNotSame($token, $response->json('data.token'));
    }

    public function test_refresh_preserves_session_chain_and_absolute_expiration(): void
    {
        $token = $this->login();
        $old = AuthSessionModel::query()->firstOrFail();

        $this->withToken($token)->postJson('/api/auth/refresh')->assertOk();
        $new = AuthSessionModel::query()->whereNull('revoked_at')->firstOrFail();

        $this->assertSame((string) $old->session_chain_id, (string) $new->session_chain_id);
        $this->assertSame((string) $old->id, (string) $new->parent_session_id);
        $this->assertTrue($old->absolute_expires_at->equalTo($new->absolute_expires_at));
    }

    public function test_refresh_rolls_back_revocation_when_new_session_emission_fails(): void
    {
        $token = $this->login();
        $real = app(AuthSessionTokenService::class);
        $failing = new class($real) extends AuthSessionTokenService
        {
            public function __construct(private readonly AuthSessionTokenService $inner) {}

            public function hashToken(string $plainToken): string
            {
                return $this->inner->hashToken($plainToken);
            }

            public function issue(
                OperationalActor $actor,
                ?Request $request = null,
                ?string $sessionChainId = null,
                ?string $parentSessionId = null,
                ?CarbonImmutable $absoluteExpiresAt = null,
            ): AuthSession {
                throw new RuntimeException('simulated emission failure');
            }
        };
        $this->app->instance(AuthSessionTokenService::class, $failing);
        $this->app->forgetInstance(OperationalSessionRefreshService::class);

        $this->withToken($token)->postJson('/api/auth/refresh')->assertStatus(500);

        $this->assertNull(AuthSessionModel::query()->firstOrFail()->revoked_at);
    }

    public function test_refresh_after_absolute_expiration_fails(): void
    {
        $token = $this->login();
        AuthSessionModel::query()->firstOrFail()->forceFill([
            'absolute_expires_at' => now()->subMinute(),
        ])->save();

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_ABSOLUTE_EXPIRED');
    }

    public function test_old_token_does_not_work_after_refresh(): void
    {
        $token = $this->login();
        $newToken = (string) $this->withToken($token)->postJson('/api/auth/refresh')->assertOk()->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');

        $this->withToken($newToken)
            ->getJson('/api/auth/me')
            ->assertOk();
    }

    public function test_refresh_with_revoked_token_fails(): void
    {
        $token = $this->login();
        AuthSessionModel::query()->firstOrFail()->forceFill([
            'revoked_at' => now(),
            'revoked_reason' => 'test',
        ])->save();

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');
    }

    public function test_refresh_with_expired_refresh_window_fails(): void
    {
        $token = $this->login();
        AuthSessionModel::query()->firstOrFail()->forceFill([
            'expires_at' => now()->subHours(2),
            'refresh_expires_at' => now()->subMinute(),
        ])->save();

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REFRESH_EXPIRED');
    }

    public function test_refresh_with_disabled_consumer_fails(): void
    {
        $token = $this->login();
        DB::table('api_consumers')->update(['enabled' => false, 'disabled_at' => now()]);

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_SESSION_CONSUMER_DISABLED');
    }

    public function test_last_seen_at_updates_on_valid_request(): void
    {
        $token = $this->login();
        $session = AuthSessionModel::query()->firstOrFail();
        $session->forceFill(['last_seen_at' => now()->subHour()])->save();
        $previous = $session->last_seen_at;

        $this->withToken($token)->getJson('/api/auth/me')->assertOk();

        $this->assertTrue(AuthSessionModel::query()->firstOrFail()->last_seen_at->greaterThan($previous));
    }

    public function test_last_seen_at_does_not_update_inside_configured_interval(): void
    {
        config()->set('app_auth.last_seen_update_interval_seconds', 300);
        $token = $this->login();
        $session = AuthSessionModel::query()->firstOrFail();
        $previous = $session->last_seen_at;

        $this->withToken($token)->getJson('/api/auth/me')->assertOk();

        $this->assertTrue(AuthSessionModel::query()->firstOrFail()->last_seen_at->equalTo($previous));
    }

    public function test_refresh_reloads_current_service_operations(): void
    {
        $token = $this->login();
        $session = AuthSessionModel::query()->firstOrFail();
        DB::table('api_consumer_operations')->where('consumer_id', $session->api_consumer_id)->delete();
        DB::table('api_consumer_operations')->insert([
            'id' => (string) Str::uuid(),
            'consumer_id' => $session->api_consumer_id,
            'operation' => 'events.read',
            'created_at' => now(),
        ]);

        $newToken = (string) $this->withToken($token)->postJson('/api/auth/refresh')->assertOk()->json('data.token');

        $this->withToken($newToken)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.operations.0', 'events.read')
            ->assertJsonMissing(['events.create']);
    }

    public function test_auth_login_rate_limit_returns_retry_after(): void
    {
        config()->set('app_auth.login_rate_limit_per_minute', 1);
        $credential = $this->persistConsumerWithCredential();
        $payload = [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => 'wrong',
            'source_system' => 'home_office',
        ];

        $this->postJson('/api/auth/token', $payload)->assertUnauthorized();
        $response = $this->postJson('/api/auth/token', $payload)
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'APP_AUTH_RATE_LIMIT_EXCEEDED');

        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_auth_refresh_rate_limit_returns_retry_after(): void
    {
        config()->set('app_auth.refresh_rate_limit_per_minute', 1);
        $token = $this->login();

        $this->withToken($token)->postJson('/api/auth/refresh')->assertOk();
        $response = $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'APP_AUTH_RATE_LIMIT_EXCEEDED');

        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_audit_does_not_contain_token_or_token_hash(): void
    {
        $token = $this->login();
        /** @var AuthSessionTokenService $tokens */
        $tokens = app(AuthSessionTokenService::class);
        $tokenHash = $tokens->hashToken($token);

        $this->withToken($token)->postJson('/api/auth/refresh')->assertOk();
        $audit = DB::table('audit_logs')->where('operation_type', 'app_session_refreshed')->first();

        $this->assertNotNull($audit);
        $encoded = json_encode($audit);
        $this->assertStringNotContainsString($token, $encoded);
        $this->assertStringNotContainsString($tokenHash, $encoded);
    }

    public function test_operational_read_routes_accept_local_session(): void
    {
        $token = $this->login();

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Source-System' => 'home_office',
        ])
            ->getJson('/api/events')
            ->assertOk();
    }

    private function login(): string
    {
        $credential = $this->persistConsumerWithCredential();

        return (string) $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk()->json('data.token');
    }

    /**
     * @return array{credential_id: string, secret: string}
     */
    private function persistConsumerWithCredential(): array
    {
        $consumerUuid = (string) Str::uuid();
        DB::table('api_consumers')->insert([
            'id' => $consumerUuid,
            'consumer_id' => 'home_office',
            'display_name' => 'Home Office',
            'entra_app_id' => 'home-office-legacy-app-id',
            'source_system' => 'home_office',
            'enabled' => true,
            'allow_all_accounts' => true,
            'description' => null,
            'disabled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['events.read', 'events.write'] as $scope) {
            DB::table('api_consumer_scopes')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerUuid,
                'scope' => $scope,
                'created_at' => now(),
            ]);
        }

        foreach (['events.create', 'events.read', 'events.update', 'events.delete'] as $operation) {
            DB::table('api_consumer_operations')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerUuid,
                'operation' => $operation,
                'created_at' => now(),
            ]);
        }

        /** @var ServiceCredentialHasher $hasher */
        $hasher = app(ServiceCredentialHasher::class);
        $secret = 'secret-home-office-'.Str::random(24);
        $credentialId = 'home_office-'.Str::lower(Str::random(16));

        DB::table('api_consumer_credentials')->insert([
            'id' => (string) Str::uuid(),
            'api_consumer_id' => $consumerUuid,
            'credential_id' => $credentialId,
            'secret_hash' => $hasher->hash($secret),
            'secret_hint' => $hasher->hint($secret),
            'status' => 'active',
            'expires_at' => null,
            'rotated_at' => null,
            'last_used_at' => null,
            'created_by' => 'test',
            'revoked_at' => null,
            'revoked_reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'credential_id' => $credentialId,
            'secret' => $secret,
        ];
    }
}
