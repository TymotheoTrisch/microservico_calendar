<?php

namespace Tests\Feature;

use App\Application\Auth\Services\AuthSessionTokenService;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Persistence\Models\ApiConsumerCredentialModel;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalAuthFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_credential_for_existing_consumer_outputs_plaintext_once(): void
    {
        $this->persistConsumer();

        $result = $this->createCredential();

        $this->assertSame(0, $result['exit_code']);
        $this->assertSame('calendar_global', $result['payload']['consumer_id']);
        $this->assertNotEmpty($result['payload']['credential_id']);
        $this->assertNotEmpty($result['payload']['client_secret']);
        $this->assertDatabaseHas('api_consumer_credentials', [
            'credential_id' => $result['payload']['credential_id'],
            'status' => 'active',
        ]);
    }

    public function test_create_credential_rejects_nonexistent_consumer(): void
    {
        $exitCode = Artisan::call('auth:service-credentials:create', [
            'consumer_id' => 'missing',
            '--json' => true,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Consumer not found', Artisan::output());
    }

    public function test_create_credential_rejects_disabled_consumer(): void
    {
        $this->persistConsumer(enabled: false);

        $exitCode = Artisan::call('auth:service-credentials:create', [
            'consumer_id' => 'calendar_global',
            '--json' => true,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Consumer is disabled', Artisan::output());
    }

    public function test_secret_is_not_saved_in_plaintext(): void
    {
        $this->persistConsumer();
        $result = $this->createCredential();
        $credential = ApiConsumerCredentialModel::query()
            ->where('credential_id', $result['payload']['credential_id'])
            ->firstOrFail();

        $this->assertNotSame($result['payload']['client_secret'], $credential->secret_hash);
        $this->assertStringNotContainsString($result['payload']['client_secret'], (string) $credential->secret_hash);
        $this->assertNotSame($result['payload']['client_secret'], $credential->secret_hint);
    }

    public function test_hash_validates_correct_secret(): void
    {
        /** @var ServiceCredentialHasher $hasher */
        $hasher = app(ServiceCredentialHasher::class);
        $secret = 'plain-secret-for-test';

        $hash = $hasher->hash($secret);

        $this->assertTrue($hasher->verify($secret, $hash));
    }

    public function test_hash_rejects_wrong_secret(): void
    {
        /** @var ServiceCredentialHasher $hasher */
        $hasher = app(ServiceCredentialHasher::class);

        $hash = $hasher->hash('correct-secret');

        $this->assertFalse($hasher->verify('wrong-secret', $hash));
    }

    public function test_list_credentials_never_outputs_plaintext_secret(): void
    {
        $this->persistConsumer();
        $result = $this->createCredential();

        $exitCode = Artisan::call('auth:service-credentials:list', [
            'consumer_id' => 'calendar_global',
        ]);

        $this->assertSame(0, $exitCode);
        $output = Artisan::output();
        $this->assertStringContainsString($result['payload']['credential_id'], $output);
        $this->assertStringNotContainsString($result['payload']['client_secret'], $output);
        $this->assertStringNotContainsString('secret_hash', $output);
    }

    public function test_revoke_credential_marks_it_revoked(): void
    {
        $this->persistConsumer();
        $result = $this->createCredential();

        $exitCode = Artisan::call('auth:service-credentials:revoke', [
            'credential_id' => $result['payload']['credential_id'],
            '--reason' => 'rotation',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertDatabaseHas('api_consumer_credentials', [
            'credential_id' => $result['payload']['credential_id'],
            'status' => 'revoked',
            'revoked_reason' => 'rotation',
        ]);
    }

    public function test_revoked_credential_is_not_counted_as_active(): void
    {
        $consumerId = $this->persistConsumer();
        $result = $this->createCredential();
        Artisan::call('auth:service-credentials:revoke', [
            'credential_id' => $result['payload']['credential_id'],
        ]);

        $activeCount = ApiConsumerCredentialModel::query()
            ->where('api_consumer_id', $consumerId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->count();

        $this->assertSame(0, $activeCount);
    }

    public function test_auth_session_saves_only_token_hash(): void
    {
        $consumer = ApiConsumerModel::query()->findOrFail($this->persistConsumer());

        /** @var AuthSessionTokenService $service */
        $service = app(AuthSessionTokenService::class);
        $session = $service->issueForTrustedService($consumer);

        $this->assertDatabaseHas('auth_sessions', [
            'id' => $session->id,
            'token_hash' => $session->tokenHash,
            'auth_mode' => 'trusted_application',
        ]);
        $this->assertDatabaseMissing('auth_sessions', [
            'token_hash' => $session->plainToken,
        ]);
        $this->assertStringNotContainsString($session->plainToken, json_encode(AuthSessionModel::query()->findOrFail($session->id)->toArray()));
    }

    public function test_expired_session_is_detectable(): void
    {
        $consumer = ApiConsumerModel::query()->findOrFail($this->persistConsumer());

        /** @var AuthSessionTokenService $service */
        $service = app(AuthSessionTokenService::class);
        $session = $service->issueForTrustedService($consumer);
        $model = AuthSessionModel::query()->findOrFail($session->id);
        $model->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->assertTrue($service->isExpired($model->fresh()));
        $this->assertNull($service->findActiveByToken($session->plainToken));
    }

    public function test_existing_consumer_commands_continue_working(): void
    {
        $this->persistConsumer();

        $this->artisan('consumers:list')
            ->expectsOutputToContain('calendar_global')
            ->assertExitCode(0);

        $exitCode = Artisan::call('consumers:show', ['consumer_id' => 'calendar_global']);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('active_local_credentials', $output);
        $this->assertStringContainsString('has_legacy_entra_app_id', $output);
    }

    public function test_prune_dry_run_preserves_and_apply_removes_only_old_session(): void
    {
        $consumer = ApiConsumerModel::query()->findOrFail($this->persistConsumer());
        $old = app(AuthSessionTokenService::class)->issueForTrustedService($consumer);
        $active = app(AuthSessionTokenService::class)->issueForTrustedService($consumer);
        AuthSessionModel::query()->where('id', $old->id)->update([
            'revoked_at' => now()->subDays(40),
            'absolute_expires_at' => now()->subDays(40),
            'refresh_expires_at' => now()->subDays(40),
        ]);

        $this->assertSame(0, Artisan::call('auth:sessions:prune', ['--retention-days' => 30, '--dry-run' => true]));
        $this->assertDatabaseHas('auth_sessions', ['id' => $old->id]);

        $this->assertSame(0, Artisan::call('auth:sessions:prune', ['--retention-days' => 30, '--apply' => true]));
        $this->assertDatabaseMissing('auth_sessions', ['id' => $old->id]);
        $this->assertDatabaseHas('auth_sessions', ['id' => $active->id]);
    }

    /**
     * @return array{exit_code: int, payload: array<string, mixed>}
     */
    private function createCredential(): array
    {
        $exitCode = Artisan::call('auth:service-credentials:create', [
            'consumer_id' => 'calendar_global',
            '--json' => true,
        ]);

        return [
            'exit_code' => $exitCode,
            'payload' => json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    private function persistConsumer(bool $enabled = true): string
    {
        $consumerId = (string) Str::uuid();
        DB::table('api_consumers')->insert([
            'id' => $consumerId,
            'consumer_id' => 'calendar_global',
            'display_name' => 'Calendar Global',
            'entra_app_id' => 'calendar-global-app-id',
            'source_system' => 'calendar_global',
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
                'consumer_id' => $consumerId,
                'scope' => $scope,
                'created_at' => now(),
            ]);
        }

        foreach (['events.read', 'events.create', 'events.update', 'events.delete'] as $operation) {
            DB::table('api_consumer_operations')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerId,
                'operation' => $operation,
                'created_at' => now(),
            ]);
        }

        return $consumerId;
    }
}
