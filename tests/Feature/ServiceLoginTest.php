<?php

namespace Tests\Feature;

use App\Application\Auth\Services\AuthSessionTokenService;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServiceLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_login_valid_for_home_office_returns_token(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $response = $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.auth_mode', 'trusted_application')
            ->assertJsonPath('data.consumer.consumer_id', 'home_office')
            ->assertJsonPath('data.consumer.source_system', 'home_office');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertNotEmpty($response->json('data.expires_at'));
    }

    public function test_service_login_valid_for_calendar_global_returns_token(): void
    {
        $credential = $this->persistConsumerWithCredential('calendar_global');

        $response = $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'calendar_global',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.consumer.consumer_id', 'calendar_global');
    }

    public function test_invalid_secret_returns_401_without_revealing_detail(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => 'wrong-secret',
            'source_system' => 'home_office',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Credenciais de integracao invalidas.')
            ->assertJsonPath('error_code', 'SERVICE_CREDENTIAL_INVALID');
    }

    public function test_missing_credential_returns_401(): void
    {
        $this->postJson('/api/auth/service-login', [
            'credential_id' => 'missing-credential',
            'client_secret' => 'any-secret',
            'source_system' => 'home_office',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Credenciais de integracao invalidas.')
            ->assertJsonPath('error_code', 'SERVICE_CREDENTIAL_INVALID');
    }

    public function test_revoked_credential_returns_401(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office', credentialStatus: 'revoked', revoked: true);

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'SERVICE_CREDENTIAL_REVOKED');
    }

    public function test_expired_credential_returns_401(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office', expiresAt: now()->subMinute());

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'SERVICE_CREDENTIAL_EXPIRED');
    }

    public function test_disabled_consumer_returns_403(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office', enabled: false);

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'SERVICE_CONSUMER_DISABLED');
    }

    public function test_divergent_source_system_returns_403(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'calendar_global',
        ])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'SERVICE_SOURCE_NOT_ALLOWED');
    }

    public function test_last_used_at_is_updated(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk();

        $this->assertNotNull(DB::table('api_consumer_credentials')->where('credential_id', $credential['credential_id'])->value('last_used_at'));
    }

    public function test_auth_session_saves_only_token_hash_and_not_plain_token(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $token = (string) $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk()->json('data.token');

        /** @var AuthSessionTokenService $tokens */
        $tokens = app(AuthSessionTokenService::class);
        $session = AuthSessionModel::query()->firstOrFail();

        $this->assertSame($tokens->hashToken($token), $session->token_hash);
        $this->assertStringNotContainsString($token, json_encode($session->toArray()));
    }

    public function test_permissions_scopes_and_operations_are_returned(): void
    {
        $credential = $this->persistConsumerWithCredential('calendar_global');

        $response = $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'calendar_global',
        ])->assertOk();

        $this->assertContains('events.write', $response->json('data.scopes'));
        $this->assertContains('events.create', $response->json('data.operations'));
        $this->assertContains('events.delete', $response->json('data.permissions'));
    }

    public function test_success_audit_is_registered(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'service_login_succeeded',
            'entity_type' => 'service_login',
            'entity_id' => 'home_office',
            'status' => 'success',
        ]);
    }

    public function test_failure_audit_does_not_contain_secret(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $secret = 'very-sensitive-wrong-secret';

        $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $secret,
            'source_system' => 'home_office',
        ])->assertUnauthorized();

        $audit = DB::table('audit_logs')->where('operation_type', 'service_login_failed')->first();

        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($secret, json_encode($audit));
        $this->assertStringNotContainsString((string) $credential['secret_hash'], json_encode($audit));
    }

    public function test_operational_read_routes_accept_service_login_token(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $token = (string) $this->postJson('/api/auth/service-login', [
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk()->json('data.token');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Source-System' => 'home_office',
        ])
            ->getJson('/api/events')
            ->assertOk();
    }

    /**
     * @return array{consumer_id: string, credential_id: string, secret: string, secret_hash: string}
     */
    private function persistConsumerWithCredential(
        string $consumerId,
        bool $enabled = true,
        string $credentialStatus = 'active',
        bool $revoked = false,
        mixed $expiresAt = null,
    ): array {
        $consumerUuid = (string) Str::uuid();
        $sourceSystem = $consumerId;
        DB::table('api_consumers')->insert([
            'id' => $consumerUuid,
            'consumer_id' => $consumerId,
            'display_name' => str_replace('_', ' ', $consumerId),
            'entra_app_id' => $consumerId.'-legacy-app-id',
            'source_system' => $sourceSystem,
            'enabled' => $enabled,
            'allow_all_accounts' => true,
            'description' => null,
            'disabled_at' => $enabled ? null : now(),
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
        $secret = 'secret-'.$consumerId.'-'.Str::random(24);
        $secretHash = $hasher->hash($secret);
        $credentialId = $consumerId.'-'.Str::lower(Str::random(16));

        DB::table('api_consumer_credentials')->insert([
            'id' => (string) Str::uuid(),
            'api_consumer_id' => $consumerUuid,
            'credential_id' => $credentialId,
            'secret_hash' => $secretHash,
            'secret_hint' => $hasher->hint($secret),
            'status' => $credentialStatus,
            'expires_at' => $expiresAt,
            'rotated_at' => null,
            'last_used_at' => null,
            'created_by' => 'test',
            'revoked_at' => $revoked ? now() : null,
            'revoked_reason' => $revoked ? 'test' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'consumer_id' => $consumerId,
            'credential_id' => $credentialId,
            'secret' => $secret,
            'secret_hash' => $secretHash,
        ];
    }
}
