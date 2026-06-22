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

class OperationalWriteRoutesAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_routes_accept_trusted_application_user_token(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $createdId = (string) $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events', $this->eventPayload($accountId, 'leader@example.test'))
            ->assertCreated()
            ->json('data.id');

        $this->withOperationalToken($token, 'home_office')
            ->patchJson('/api/events/'.$createdId, ['title' => 'Updated by trusted user'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated by trusted user');

        $this->withOperationalToken($token, 'home_office')
            ->deleteJson('/api/events/'.$createdId)
            ->assertNoContent();

        $this->assertNotNull(DB::table('calendar_events')->where('id', $createdId)->value('deleted_at'));
    }

    public function test_local_invalid_token_does_not_fall_back_for_write_routes(): void
    {
        $this->withOperationalToken(str_repeat('a', 96), 'home_office')
            ->postJson('/api/events', [])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_legacy_m2m_token_is_rejected_for_write_routes(): void
    {
        $accountId = $this->persistCalendarAccount('legacy@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken('legacy-entra-m2m-jwt', 'home_office')
            ->postJson('/api/events', $this->eventPayload($accountId, 'legacy@example.test'))
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_x_source_system_divergence_returns_403_for_write_routes(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'calendar_global')
            ->postJson('/api/events', $this->eventPayload($accountId, 'leader@example.test'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_SOURCE_SYSTEM_MISMATCH');
    }

    public function test_create_respects_profile_write_scope(): void
    {
        $own = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');
        $team = $this->persistCalendarAccount('team-peer@example.test', 'team-a', 'sector-b');
        $outside = $this->persistCalendarAccount('outside@example.test', 'team-b', 'sector-b');

        $readOnlyToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only', 'read-only-create');
        $this->withOperationalToken($readOnlyToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($own, 'leader@example.test'))
            ->assertForbidden();

        $ownWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write', 'own-write-create');
        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($own, 'leader@example.test'))
            ->assertCreated();
        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($team, 'team-peer@example.test'))
            ->assertForbidden();

        $teamWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write', 'team-write-create');
        $this->withOperationalToken($teamWriteToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($team, 'team-peer@example.test'))
            ->assertCreated();
        $this->withOperationalToken($teamWriteToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($outside, 'outside@example.test'))
            ->assertForbidden();

        $ownWriteTeamReadToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_read', 'own-write-team-read-create');
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($own, 'leader@example.test'))
            ->assertCreated();
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($team, 'team-peer@example.test'))
            ->assertForbidden();
        $this->withOperationalToken($ownWriteTeamReadToken, 'home_office')
            ->postJson('/api/events', $this->eventPayload($outside, 'outside@example.test'))
            ->assertForbidden();
    }

    public function test_event_create_does_not_register_missing_calendar_account(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write', 'no-bootstrap-create');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events', [
                'owner_email' => 'missing.account@example.test',
                'event_type' => 'personal_event',
                'title' => 'Should not bootstrap account',
                'starts_at' => '2026-04-08T10:00:00Z',
                'ends_at' => '2026-04-08T11:00:00Z',
                'timezone' => 'UTC',
                'is_all_day' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonStructure(['details' => ['owner_email']]);

        $this->assertDatabaseMissing('calendar_accounts', [
            'owner_email' => 'missing.account@example.test',
        ]);
    }

    public function test_update_respects_profile_write_scope_and_does_not_mutate_outside_scope(): void
    {
        $own = $this->seedEvent('leader@example.test', 'team-a', 'sector-a');
        $team = $this->seedEvent('team-peer@example.test', 'team-a', 'sector-b');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b');

        $readOnlyToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only', 'read-only-update');
        $this->withOperationalToken($readOnlyToken, 'home_office')
            ->patchJson('/api/events/'.$own['event_id'], ['title' => 'Blocked read only'])
            ->assertForbidden();

        $ownWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write', 'own-write-update');
        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->patchJson('/api/events/'.$own['event_id'], ['title' => 'Own updated'])
            ->assertOk();
        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->patchJson('/api/events/'.$team['event_id'], ['title' => 'Blocked team'])
            ->assertForbidden();

        $teamWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write', 'team-write-update');
        $this->withOperationalToken($teamWriteToken, 'home_office')
            ->patchJson('/api/events/'.$team['event_id'], ['title' => 'Team updated'])
            ->assertOk();
        $this->withOperationalToken($teamWriteToken, 'home_office')
            ->patchJson('/api/events/'.$outside['event_id'], ['title' => 'Blocked outside'])
            ->assertForbidden();

        $this->assertSame('Operational write outside@example.test', DB::table('calendar_events')->where('id', $outside['event_id'])->value('title'));
    }

    public function test_delete_respects_profile_write_scope_and_does_not_soft_delete_or_create_job_outside_scope(): void
    {
        $own = $this->seedEvent('leader@example.test', 'team-a', 'sector-a');
        $team = $this->seedEvent('team-peer@example.test', 'team-a', 'sector-b');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b');

        $readOnlyToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only', 'read-only-delete');
        $this->withOperationalToken($readOnlyToken, 'home_office')
            ->deleteJson('/api/events/'.$own['event_id'])
            ->assertForbidden();

        $ownWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write', 'own-write-delete');
        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->deleteJson('/api/events/'.$own['event_id'])
            ->assertNoContent();

        $teamWriteToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write', 'team-write-delete');
        $this->withOperationalToken($teamWriteToken, 'home_office')
            ->deleteJson('/api/events/'.$team['event_id'])
            ->assertNoContent();
        $this->withOperationalToken($teamWriteToken, 'home_office')
            ->deleteJson('/api/events/'.$outside['event_id'])
            ->assertForbidden();

        $this->assertNull(DB::table('calendar_events')->where('id', $outside['event_id'])->value('deleted_at'));
        $this->assertFalse(DB::table('sync_jobs')->where('calendar_event_id', $outside['event_id'])->exists());
    }

    public function test_trusted_application_local_token_can_write_with_explicit_technical_grant(): void
    {
        $token = $this->trustedApplicationToken('home_office', ['events.write'], ['events.create', 'events.update', 'events.delete']);
        $accountId = $this->persistCalendarAccount('technical@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events', $this->eventPayload($accountId, 'technical@example.test'))
            ->assertCreated();
    }

    public function test_external_consumer_cannot_spoof_source_system_from_payload(): void
    {
        $token = $this->trustedApplicationToken('external_partner', ['events.write'], ['events.create']);
        $accountId = $this->persistCalendarAccount('spoof@example.test', 'team-a', 'sector-a');

        $eventId = (string) $this->withOperationalToken($token, 'external_partner')
            ->postJson('/api/events', [
                ...$this->eventPayload($accountId, 'spoof@example.test'),
                'source_system' => 'calendar_global',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->assertSame(
            'external_partner',
            DB::table('calendar_events')->where('id', $eventId)->value('source_system'),
        );
    }

    public function test_external_consumer_cannot_use_disallowed_graph_publication_profile(): void
    {
        $token = $this->trustedApplicationToken('external_partner', ['events.write'], ['events.create']);
        $accountId = $this->persistCalendarAccount('graph-blocked@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'external_partner')
            ->postJson('/api/events', [
                ...$this->eventPayload($accountId, 'graph-blocked@example.test'),
                'metadata' => ['graph_publication_profile' => 'calendar_event'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('calendar_events', [
            'owner_email' => 'graph-blocked@example.test',
            'title' => 'Operational write create',
        ]);
    }

    public function test_trusted_application_token_does_not_bypass_account_grants(): void
    {
        $token = $this->trustedApplicationToken('restricted_partner', ['events.write'], ['events.create']);
        DB::table('api_consumers')
            ->where('consumer_id', 'restricted_partner')
            ->update(['allow_all_accounts' => false, 'updated_at' => now()]);

        $accountId = $this->persistCalendarAccount('restricted-target@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'restricted_partner')
            ->postJson('/api/events', $this->eventPayload($accountId, 'restricted-target@example.test'))
            ->assertForbidden();

        $this->assertDatabaseMissing('calendar_events', [
            'owner_email' => 'restricted-target@example.test',
            'title' => 'Operational write create',
        ]);
    }

    public function test_generic_consumer_can_create_available_home_office_event_when_authorized(): void
    {
        $token = $this->trustedApplicationToken('external_partner', ['events.write', 'sync.admin'], ['events.create']);
        $accountId = $this->persistCalendarAccount('available@example.test', 'team-a', 'sector-a');

        $eventId = (string) $this->withOperationalToken($token, 'external_partner')
            ->postJson('/api/events', [
                ...$this->eventPayload($accountId, 'available@example.test'),
                'event_type' => 'home_office',
                'is_all_day' => true,
                'starts_at' => '2026-04-08T00:00:00Z',
                'ends_at' => '2026-04-09T00:00:00Z',
                'show_as' => 'free',
                'metadata' => ['graph_publication_profile' => 'presence'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_system', 'external_partner')
            ->assertJsonPath('data.event_type', 'home_office')
            ->json('data.id');

        $this->assertSame('free', DB::table('calendar_events')->where('id', $eventId)->value('show_as'));
        $this->assertTrue(
            DB::table('sync_jobs')
                ->where('job_type', 'graph_home_office_create')
                ->where('payload->event_id', $eventId)
                ->exists(),
        );
    }

    private function trustedApplicationUserToken(
        string $email,
        string $profile,
        string $userToken = 'valid-user-token',
        string $sourceSystem = 'home_office',
    ): string {
        $credential = $this->persistConsumerWithCredential(
            $sourceSystem,
            ['events.read', 'events.write', 'sync.read'],
            ['events.read', 'events.create', 'events.update', 'events.delete', 'sync.read'],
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

    /**
     * @return array{event_id: string, account_id: string}
     */
    private function seedEvent(string $ownerEmail, string $teamCode, string $sectorCode, string $sourceSystem = 'home_office'): array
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
            'source_system' => $sourceSystem,
            'title' => 'Operational write '.$ownerEmail,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => 'operational-write-'.(string) Str::uuid(),
            'external_reference' => 'external-'.(string) Str::uuid(),
            'metadata' => json_encode(['graph_publication_profile' => 'none'], JSON_THROW_ON_ERROR),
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

        return ['event_id' => $eventId, 'account_id' => $accountId];
    }

    private function persistCalendarAccount(
        string $ownerEmail,
        string $teamCode,
        string $sectorCode,
        ?string $profile = null,
        ?EntraUserClaims $claims = null,
    ): string {
        $existing = DB::table('calendar_accounts')->where('owner_email', mb_strtolower($ownerEmail))->value('id');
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
            'owner_email' => mb_strtolower($ownerEmail),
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

    private function eventPayload(string $calendarAccountId, string $ownerEmail): array
    {
        return [
            'calendar_account_id' => $calendarAccountId,
            'owner_email' => mb_strtolower($ownerEmail),
            'event_type' => 'personal_event',
            'title' => 'Operational write create',
            'description' => 'Created from operational token',
            'starts_at' => '2026-04-08T10:00:00Z',
            'ends_at' => '2026-04-08T11:00:00Z',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'idempotency_key' => 'operational-write-'.(string) Str::uuid(),
            'metadata' => [
                'graph_publication_profile' => 'none',
            ],
        ];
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
