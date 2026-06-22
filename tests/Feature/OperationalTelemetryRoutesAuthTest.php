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
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalTelemetryRoutesAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_telemetry_accepts_trusted_application_user_token_for_own_event(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $event = $this->seedTelemetryEvent('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertOk()
            ->assertJsonPath('data.event.id', $event['event_id'])
            ->assertJsonPath('data.event.owner_email', 'leader@example.test');
    }

    public function test_invalid_expired_and_revoked_local_tokens_do_not_fall_back_for_telemetry(): void
    {
        $event = $this->seedTelemetryEvent('leader@example.test', 'team-a', 'sector-a');
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');

        $this->withOperationalToken(str_repeat('a', 96), 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');

        $this->sessionForToken($token)->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_EXPIRED');

        $revokedToken = $this->trustedApplicationUserToken('revoked@example.test', 'own_read_only', 'revoked-telemetry-token');
        $revokedEvent = $this->seedTelemetryEvent('revoked@example.test', 'team-a', 'sector-a');
        $this->sessionForToken($revokedToken)->forceFill(['revoked_at' => now()])->save();
        $this->withOperationalToken($revokedToken, 'home_office')
            ->getJson('/api/events/'.$revokedEvent['event_id'].'/telemetry')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');
    }

    public function test_legacy_m2m_token_is_rejected_for_telemetry(): void
    {
        $event = $this->seedTelemetryEvent('legacy@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken('legacy-entra-m2m-jwt', 'calendar_global')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_x_source_system_divergence_returns_403_for_telemetry(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $event = $this->seedTelemetryEvent('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'calendar_global')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_SOURCE_SYSTEM_MISMATCH');
    }

    public function test_telemetry_respects_own_team_sector_and_team_read_profiles(): void
    {
        $own = $this->seedTelemetryEvent('leader@example.test', 'team-a', 'sector-a');
        $team = $this->seedTelemetryEvent('team-peer@example.test', 'team-a', 'sector-b');
        $sector = $this->seedTelemetryEvent('sector-peer@example.test', 'team-b', 'sector-a');
        $outside = $this->seedTelemetryEvent('outside@example.test', 'team-b', 'sector-b');

        $ownToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $this->withOperationalToken($ownToken, 'home_office')->getJson('/api/events/'.$own['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($ownToken, 'home_office')->getJson('/api/events/'.$team['event_id'].'/telemetry')->assertNotFound();

        $teamSectorToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read', 'team-sector-telemetry');
        $this->withOperationalToken($teamSectorToken, 'home_office')->getJson('/api/events/'.$team['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($teamSectorToken, 'home_office')->getJson('/api/events/'.$sector['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($teamSectorToken, 'home_office')->getJson('/api/events/'.$outside['event_id'].'/telemetry')->assertNotFound();

        $ownWriteTeamReadToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_read', 'own-write-team-read-telemetry');
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')->getJson('/api/events/'.$own['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')->getJson('/api/events/'.$team['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')->getJson('/api/events/'.$sector['event_id'].'/telemetry')->assertNotFound();
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')->getJson('/api/events/'.$outside['event_id'].'/telemetry')->assertNotFound();
    }

    public function test_home_office_and_calendar_global_follow_same_telemetry_scope_rules(): void
    {
        $team = $this->seedTelemetryEvent('team-peer@example.test', 'team-a', 'sector-b');
        $outside = $this->seedTelemetryEvent('outside@example.test', 'team-b', 'sector-b');
        $homeToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read', 'home-telemetry', 'home_office');
        $calendarGlobalToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read', 'calendar-global-telemetry', 'calendar_global');

        $this->withOperationalToken($homeToken, 'home_office')->getJson('/api/events/'.$team['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($calendarGlobalToken, 'calendar_global')->getJson('/api/events/'.$team['event_id'].'/telemetry')->assertOk();
        $this->withOperationalToken($homeToken, 'home_office')->getJson('/api/events/'.$outside['event_id'].'/telemetry')->assertNotFound();
        $this->withOperationalToken($calendarGlobalToken, 'calendar_global')->getJson('/api/events/'.$outside['event_id'].'/telemetry')->assertNotFound();
    }

    public function test_trusted_application_technical_token_is_blocked_by_default_and_allowed_with_explicit_telemetry_grant(): void
    {
        $event = $this->seedTelemetryEvent('technical@example.test', 'team-a', 'sector-a');
        $blocked = $this->trustedApplicationToken('home_office', ['sync.read'], ['sync.read']);

        $this->withOperationalToken($blocked, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');

        $allowed = $this->trustedApplicationToken('home_office', ['sync.read'], ['sync.read', 'telemetry.read']);
        $this->withOperationalToken($allowed, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertOk();
    }

    public function test_telemetry_include_payload_remains_sanitized_and_request_audit_has_operational_context(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $event = $this->seedTelemetryEvent('leader@example.test', 'team-a', 'sector-a');
        $this->insertSensitiveTelemetryData($event['event_id'], $event['account_id']);

        $response = $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry?include_payload=true')
            ->assertOk()
            ->assertJsonPath('data.sync_jobs.0.payload.client_secret', '[REDACTED]')
            ->assertJsonPath('data.sync_jobs.0.payload.token_hash', '[REDACTED]')
            ->assertJsonPath('data.integration_errors.0.context.microsoft_token', '[REDACTED]')
            ->assertJsonPath('data.audit_logs.0.metadata.secret_hash', '[REDACTED]');

        $encodedResponse = json_encode($response->json('data'), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('plain-client-secret', $encodedResponse);
        $this->assertStringNotContainsString('plain-token-hash', $encodedResponse);
        $this->assertStringNotContainsString('plain-microsoft-token', $encodedResponse);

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
        $this->assertSame($event['account_id'], $decoded['target']['target_calendar_account_id'] ?? null);
        $this->assertSame('leader@example.test', $decoded['target']['target_owner_email'] ?? null);
        $this->assertSame('telemetry.read', $decoded['operation'] ?? null);

        $encodedAudit = json_encode($decoded, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $encodedAudit);
        $this->assertStringNotContainsString('client_secret', $encodedAudit);
        $this->assertStringNotContainsString('secret_hash', $encodedAudit);
        $this->assertStringNotContainsString('token_hash', $encodedAudit);
        $this->assertStringNotContainsString('plain-microsoft-token', $encodedAudit);
    }

    /**
     * @return array{event_id: string, account_id: string}
     */
    private function seedTelemetryEvent(string $ownerEmail, string $teamCode, string $sectorCode): array
    {
        $accountId = $this->persistCalendarAccount($ownerEmail, $teamCode, $sectorCode);
        $eventId = (string) Str::uuid();
        $now = now();

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => mb_strtolower($ownerEmail),
            'team_code' => $teamCode,
            'team_name' => 'Team '.$teamCode,
            'sector_code' => $sectorCode,
            'sector_name' => 'Sector '.$sectorCode,
            'leader_email' => null,
            'organization_resolution_status' => 'resolved',
            'event_type' => 'personal_event',
            'authority' => 'external_source',
            'source_system' => 'calendar_global',
            'title' => 'Operational telemetry '.$ownerEmail,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => 'operational-telemetry-'.(string) Str::uuid(),
            'external_reference' => 'external-'.(string) Str::uuid(),
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'location' => null,
            'locations' => null,
            'attendees' => null,
            'response_requested' => true,
            'allow_new_time_proposals' => true,
            'hide_attendees' => false,
            'importance' => 'normal',
            'sensitivity' => 'normal',
            'show_as' => 'busy',
            'is_online_meeting' => false,
            'online_meeting_provider' => 'unknown',
            'online_meeting' => null,
            'recurrence' => null,
            'response_status' => null,
            'organizer' => null,
            'is_organizer' => false,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('event_links')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-'.$eventId,
            'link_status' => 'linked',
            'last_synced_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return ['event_id' => $eventId, 'account_id' => $accountId];
    }

    private function insertSensitiveTelemetryData(string $eventId, string $accountId): void
    {
        DB::table('sync_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => 'graph_calendar_global_update',
            'source_system' => 'calendar_global',
            'status' => 'failed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'started_at' => now(),
            'finished_at' => now(),
            'processed_count' => 0,
            'failed_count' => 1,
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Authorization: Bearer plain-microsoft-token client_secret=plain-client-secret',
            'payload' => json_encode([
                'event_id' => $eventId,
                'calendar_account_id' => $accountId,
                'client_secret' => 'plain-client-secret',
                'token_hash' => 'plain-token-hash',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_calendar_global_update',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Graph failed token=plain-microsoft-token',
            'payload' => json_encode([
                'event_id' => $eventId,
                'microsoft_token' => 'plain-microsoft-token',
            ], JSON_THROW_ON_ERROR),
            'retryable' => false,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'request_id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'source_system' => 'calendar_global',
            'operation_type' => 'graph_calendar_global_update',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'provider' => 'microsoft_graph',
            'status' => 'failed',
            'duration_ms' => 10,
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'secret_hash=plain-secret-hash',
            'metadata' => json_encode([
                'event_id' => $eventId,
                'secret_hash' => 'plain-secret-hash',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    private function trustedApplicationUserToken(
        string $email,
        string $profile,
        string $userToken = 'valid-user-token',
        string $sourceSystem = 'home_office',
    ): string {
        $credential = $this->persistConsumerWithCredential($sourceSystem, ['events.read', 'sync.read'], ['events.read', 'sync.read', 'telemetry.read']);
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
