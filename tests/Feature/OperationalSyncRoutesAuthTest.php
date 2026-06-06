<?php

namespace Tests\Feature;

use App\Application\Auth\DTOs\EntraUserClaims;
use App\Application\Auth\Services\AuthSessionTokenService;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use App\Infrastructure\Security\AppEntraUserTokenValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalSyncRoutesAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_routes_accept_trusted_application_user_token_for_own_account(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_full_account');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/incremental')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_incremental_account');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/range', [
                'starts_at' => '2026-04-08T00:00:00Z',
                'ends_at' => '2026-04-09T00:00:00Z',
            ])
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_range_account');

        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_full_account',
            'source_system' => 'home_office',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_incremental_account',
            'source_system' => 'home_office',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_range_account',
            'source_system' => 'home_office',
        ]);
    }

    public function test_invalid_expired_and_revoked_local_tokens_do_not_fall_back_for_sync_routes(): void
    {
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');

        $this->withOperationalToken(str_repeat('a', 96), 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');

        $this->sessionForToken($token)->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_EXPIRED');

        $revokedToken = $this->trustedApplicationUserToken('revoked@example.test', 'own_read_write', 'revoked-sync-token');
        $revokedAccountId = $this->persistCalendarAccount('revoked@example.test', 'team-a', 'sector-a');
        $this->sessionForToken($revokedToken)->forceFill(['revoked_at' => now()])->save();
        $this->withOperationalToken($revokedToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$revokedAccountId.'/full')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');
    }

    public function test_legacy_m2m_token_is_rejected_for_sync_routes(): void
    {
        $accountId = $this->persistCalendarAccount('legacy@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken('legacy-entra-m2m-jwt', 'calendar_global')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_x_source_system_divergence_returns_403_for_sync_routes(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'calendar_global')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_SOURCE_SYSTEM_MISMATCH');
    }

    public function test_read_only_user_and_outside_scope_user_do_not_create_sync_jobs(): void
    {
        Queue::fake();
        $ownAccountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');
        $outsideAccountId = $this->persistCalendarAccount('outside@example.test', 'team-b', 'sector-b');
        $jobsBefore = DB::table('sync_jobs')->count();

        $readOnlyToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only', 'read-only-sync');
        $this->withOperationalToken($readOnlyToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$ownAccountId.'/full')
            ->assertForbidden();

        $ownWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write', 'own-write-sync');
        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$outsideAccountId.'/full')
            ->assertForbidden();

        $this->assertSame($jobsBefore, DB::table('sync_jobs')->count());
    }

    public function test_team_sector_and_global_profiles_control_sync_execution_scope(): void
    {
        Queue::fake();
        $teamAccountId = $this->persistCalendarAccount('team-peer@example.test', 'team-a', 'sector-b');
        $sectorAccountId = $this->persistCalendarAccount('sector-peer@example.test', 'team-b', 'sector-a');
        $outsideAccountId = $this->persistCalendarAccount('outside@example.test', 'team-b', 'sector-b');

        $teamSectorToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write', 'team-sector-sync');
        $this->withOperationalToken($teamSectorToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$teamAccountId.'/incremental')
            ->assertAccepted();
        $this->withOperationalToken($teamSectorToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$sectorAccountId.'/range', [
                'starts_at' => '2026-04-08T00:00:00Z',
                'ends_at' => '2026-04-09T00:00:00Z',
            ])
            ->assertAccepted();
        $this->withOperationalToken($teamSectorToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$outsideAccountId.'/incremental')
            ->assertForbidden();

        $globalToken = $this->trustedApplicationUserToken('leader@example.test', 'calendar_global_access', 'global-sync');
        $this->withOperationalToken($globalToken, 'home_office')
            ->postJson('/api/sync/accounts/'.$outsideAccountId.'/full')
            ->assertAccepted();
    }

    public function test_recover_archive_and_reprocess_require_write_scope_and_preserve_blocked_state(): void
    {
        Queue::fake();
        $ownAccountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');
        $outsideAccountId = $this->persistCalendarAccount('outside@example.test', 'team-b', 'sector-b');
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $outsideJobId = $this->insertFailedSyncJob($outsideAccountId);
        $ownJobId = $this->insertFailedSyncJob($ownAccountId);
        $jobsBefore = DB::table('sync_jobs')->count();

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$outsideAccountId.'/recover', ['force' => true])
            ->assertForbidden();
        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/jobs/'.$outsideJobId.'/reprocess')
            ->assertForbidden();

        $this->assertSame($jobsBefore, DB::table('sync_jobs')->count());
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $outsideAccountId,
            'deleted_at' => null,
        ]);

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$ownAccountId.'/recover', ['force' => true])
            ->assertOk()
            ->assertJsonPath('data.operation', 'sync_account_recovery');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/jobs/'.$ownJobId.'/reprocess')
            ->assertAccepted();

        $this->withOperationalToken($token, 'home_office')
            ->deleteJson('/api/sync/accounts/'.$ownAccountId)
            ->assertOk()
            ->assertJsonPath('data.operation', 'archive_calendar_account');
    }

    public function test_trusted_application_technical_token_is_blocked_for_sync_execution_by_default(): void
    {
        $accountId = $this->persistCalendarAccount('technical@example.test', 'team-a', 'sector-a');
        $token = $this->trustedApplicationToken(
            'home_office',
            ['sync.admin'],
            ['sync.full', 'sync.incremental', 'sync.range', 'sync.recover', 'sync.account.archive', 'sync.job.reprocess'],
        );

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');
    }

    public function test_sync_audit_contains_actor_and_target_context_without_sensitive_values(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/incremental')
            ->assertAccepted();

        $metadata = DB::table('audit_logs')
            ->where('operation_type', 'consumer_request_authorization')
            ->latest('created_at')
            ->value('metadata');
        $this->assertIsString($metadata);
        $decoded = json_decode($metadata, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('trusted_application_user', $decoded['auth_mode'] ?? null);
        $this->assertSame('calendar_account', $decoded['subject_type'] ?? null);
        $this->assertSame('home_office', $decoded['source_system'] ?? null);
        $this->assertSame('leader@example.test', $decoded['actor_owner_email'] ?? null);
        $this->assertSame($accountId, $decoded['target']['target_calendar_account_id'] ?? null);
        $this->assertSame('leader@example.test', $decoded['target']['target_owner_email'] ?? null);
        $this->assertSame('sync.incremental', $decoded['operation'] ?? null);

        $encoded = json_encode($decoded, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $encoded);
        $this->assertStringNotContainsString('client_secret', $encoded);
        $this->assertStringNotContainsString('secret_hash', $encoded);
        $this->assertStringNotContainsString('token_hash', $encoded);
    }

    private function insertFailedSyncJob(string $accountId): string
    {
        $jobId = (string) Str::uuid();
        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => 'sync_full_account',
            'source_system' => 'calendar_global',
            'status' => 'failed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'started_at' => now()->subMinutes(10),
            'finished_at' => now()->subMinutes(9),
            'processed_count' => 0,
            'failed_count' => 1,
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Graph failed.',
            'payload' => json_encode(['calendar_account_id' => $accountId], JSON_THROW_ON_ERROR),
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(9),
        ]);

        return $jobId;
    }

    private function trustedApplicationUserToken(
        string $email,
        string $profile,
        string $userToken = 'valid-user-token',
        string $sourceSystem = 'home_office',
    ): string {
        $credential = $this->persistConsumerWithCredential(
            $sourceSystem,
            ['events.read', 'events.write', 'sync.read', 'sync.admin'],
            ['events.read', 'sync.read'],
        );
        $claims = $this->claims($email);
        $this->persistCalendarAccount($email, 'team-a', 'sector-a', $profile, $claims);
        $this->fakeUserValidator([$userToken => $claims]);

        return (string) $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application_user',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => $sourceSystem,
            'user_assertion' => [
                'provider' => 'microsoft_entra',
                'token_type' => 'id_token',
                'token' => $userToken,
            ],
        ])->assertOk()->json('data.token');
    }

    /**
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $operations
     */
    private function trustedApplicationToken(string $sourceSystem, array $scopes, array $operations): string
    {
        $credential = $this->persistConsumerWithCredential($sourceSystem, $scopes, $operations);

        return (string) $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => $sourceSystem,
        ])->assertOk()->json('data.token');
    }

    private function persistCalendarAccount(
        string $ownerEmail,
        string $teamCode,
        string $sectorCode,
        ?string $profile = null,
        ?EntraUserClaims $claims = null,
    ): string {
        $owner = mb_strtolower($ownerEmail);
        $existing = DB::table('calendar_accounts')->where('owner_email', $owner)->value('id');
        if (is_string($existing)) {
            if ($profile !== null) {
                DB::table('calendar_accounts')->where('id', $existing)->update([
                    'team_code' => $teamCode,
                    'sector_code' => $sectorCode,
                    'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', $profile)->value('id'),
                    'updated_at' => now(),
                ]);
            }

            return $existing;
        }

        $accountId = (string) Str::uuid();
        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'microsoft_graph',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $owner,
            'team_code' => $teamCode,
            'team_name' => 'Team '.$teamCode,
            'sector_code' => $sectorCode,
            'sector_name' => 'Sector '.$sectorCode,
            'leader_email' => null,
            'external_identifiers' => null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'organization_resolved_at' => now(),
            'sync_enabled' => true,
            'panel_access_enabled' => false,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => $profile !== null ? DB::table('admin_calendar_access_profiles')->where('code', $profile)->value('id') : null,
            'entra_object_id' => $claims?->objectId,
            'entra_tenant_id' => $claims?->tenantId,
            'last_synced_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);

        return $accountId;
    }

    /**
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $operations
     * @return array{credential_id: string, secret: string}
     */
    private function persistConsumerWithCredential(string $consumerId, array $scopes, array $operations): array
    {
        $consumerUuid = DB::table('api_consumers')->where('consumer_id', $consumerId)->value('id');

        if (! is_string($consumerUuid)) {
            $consumerUuid = (string) Str::uuid();
            DB::table('api_consumers')->insert([
                'id' => $consumerUuid,
                'consumer_id' => $consumerId,
                'display_name' => str_replace('_', ' ', $consumerId),
                'entra_app_id' => $consumerId.'-legacy-app-id',
                'source_system' => $consumerId,
                'enabled' => true,
                'allow_all_accounts' => true,
                'description' => null,
                'disabled_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($scopes as $scope) {
            DB::table('api_consumer_scopes')->updateOrInsert(
                ['consumer_id' => $consumerUuid, 'scope' => $scope],
                ['id' => (string) Str::uuid(), 'created_at' => now()],
            );
        }

        foreach ($operations as $operation) {
            DB::table('api_consumer_operations')->updateOrInsert(
                ['consumer_id' => $consumerUuid, 'operation' => $operation],
                ['id' => (string) Str::uuid(), 'created_at' => now()],
            );
        }

        /** @var ServiceCredentialHasher $hasher */
        $hasher = app(ServiceCredentialHasher::class);
        $secret = 'secret-'.$consumerId.'-'.Str::random(24);
        $credentialId = $consumerId.'-'.Str::lower(Str::random(16));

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

        return ['credential_id' => $credentialId, 'secret' => $secret];
    }

    /**
     * @param  array<string, EntraUserClaims|EntraJwtValidationException>  $tokens
     */
    private function fakeUserValidator(array $tokens): void
    {
        $this->app->instance(AppEntraUserTokenValidator::class, new class($tokens) extends AppEntraUserTokenValidator {
            /**
             * @param  array<string, EntraUserClaims|EntraJwtValidationException>  $tokens
             */
            public function __construct(private readonly array $tokens) {}

            public function validate(string $jwt): EntraUserClaims
            {
                $result = $this->tokens[$jwt] ?? null;

                if ($result instanceof EntraJwtValidationException) {
                    throw $result;
                }

                if ($result instanceof EntraUserClaims) {
                    return $result;
                }

                throw new EntraJwtValidationException('app_user_jwt_invalid_signature', 'APP_AUTH_USER_ASSERTION_INVALID', 'invalid');
            }
        });
    }

    private function claims(string $email): EntraUserClaims
    {
        $objectId = 'oid-'.Str::slug($email);

        return new EntraUserClaims(
            objectId: $objectId,
            tenantId: 'tenant-id',
            email: mb_strtolower($email),
            name: 'Leader Test',
            rawClaims: [
                'oid' => $objectId,
                'tid' => 'tenant-id',
                'preferred_username' => mb_strtolower($email),
            ],
        );
    }

    private function sessionForToken(string $token): AuthSessionModel
    {
        /** @var AuthSessionTokenService $tokens */
        $tokens = app(AuthSessionTokenService::class);

        return AuthSessionModel::query()
            ->where('token_hash', $tokens->hashToken($token))
            ->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    private function withOperationalToken(string $token, string $sourceSystem): self
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Source-System' => $sourceSystem,
            'Accept' => 'application/json',
        ]);
    }
}
