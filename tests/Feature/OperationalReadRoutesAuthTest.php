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

class OperationalReadRoutesAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_events_list_accepts_trusted_application_user_token(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $own = $this->seedEvent('leader@example.test', 'team-a', 'sector-a');
        $other = $this->seedEvent('other@example.test', 'team-b', 'sector-b');

        $response = $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($own['event_id'], $ids);
        $this->assertNotContains($other['event_id'], $ids);
    }

    public function test_local_invalid_expired_and_revoked_tokens_do_not_fall_back_to_legacy(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');

        $this->withOperationalToken(str_repeat('a', 96), 'home_office')
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');

        $this->sessionForToken($token)->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_EXPIRED');

        $token = $this->trustedApplicationUserToken('revoked@example.test', 'own_read_only', 'revoked-user-token');
        $this->sessionForToken($token)->forceFill(['revoked_at' => now()])->save();
        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_REVOKED');
    }

    public function test_legacy_m2m_token_is_rejected(): void
    {
        $this->withOperationalToken('legacy-entra-m2m-jwt', 'calendar_global')
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_x_source_system_divergence_returns_403_and_health_stays_public(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');

        $this->withOperationalToken($token, 'calendar_global')
            ->getJson('/api/events')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_SOURCE_SYSTEM_MISMATCH');

        $this->getJson('/api/health/live')->assertOk();
    }

    public function test_read_scopes_follow_calendar_account_profile(): void
    {
        $own = $this->seedEvent('leader@example.test', 'team-a', 'sector-a');
        $team = $this->seedEvent('team-peer@example.test', 'team-a', 'sector-b');
        $sector = $this->seedEvent('sector-peer@example.test', 'team-b', 'sector-a');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b');

        $ownToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $ownIds = array_column($this->withOperationalToken($ownToken, 'home_office')->getJson('/api/events')->assertOk()->json('data.items'), 'id');
        $this->assertSame([$own['event_id']], $ownIds);

        $teamSectorToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read', 'team-sector-token');
        $teamSectorIds = array_column($this->withOperationalToken($teamSectorToken, 'home_office')->getJson('/api/events')->assertOk()->json('data.items'), 'id');
        $this->assertContains($own['event_id'], $teamSectorIds);
        $this->assertContains($team['event_id'], $teamSectorIds);
        $this->assertContains($sector['event_id'], $teamSectorIds);
        $this->assertNotContains($outside['event_id'], $teamSectorIds);

        $ownWriteTeamReadToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_read', 'own-write-team-read-token');
        $ownWriteTeamReadIds = array_column($this->withOperationalToken($ownWriteTeamReadToken, 'home_office')->getJson('/api/events')->assertOk()->json('data.items'), 'id');
        $this->assertContains($own['event_id'], $ownWriteTeamReadIds);
        $this->assertContains($team['event_id'], $ownWriteTeamReadIds);
        $this->assertNotContains($sector['event_id'], $ownWriteTeamReadIds);
        $this->assertNotContains($outside['event_id'], $ownWriteTeamReadIds);
    }

    public function test_event_detail_outside_scope_returns_404(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b');

        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events/'.$outside['event_id'])
            ->assertNotFound();
    }

    public function test_calendar_view_and_sync_status_respect_scope(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read');
        $own = $this->seedEvent('leader@example.test', 'team-a', 'sector-a');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b');

        $view = $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00Z&ends_at=2026-04-09T00:00:00Z')
            ->assertOk();
        $viewIds = array_column($view->json('data.items'), 'id');
        $this->assertContains($own['event_id'], $viewIds);
        $this->assertNotContains($outside['event_id'], $viewIds);

        $sync = $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/sync-status')
            ->assertOk();
        $accountIds = array_column($sync->json('data.account_statuses'), 'calendar_account_id');
        $this->assertContains($own['account_id'], $accountIds);
        $this->assertNotContains($outside['account_id'], $accountIds);
    }

    public function test_calendar_view_and_events_filter_graph_event_by_owner_email_and_local_range(): void
    {
        $event = $this->seedEvent(
            ownerEmail: 'graph-owner@example.test',
            teamCode: 'team-a',
            sectorCode: 'sector-a',
            sourceSystem: 'microsoft_graph',
            startsAt: '2026-06-10 23:30:00',
            endsAt: '2026-06-11 00:00:00',
        );
        $token = $this->trustedApplicationUserToken('graph-owner@example.test', 'global_read_write', 'graph-owner-token', 'calendar_global');
        $query = 'starts_at=2026-06-10T00:00:00&ends_at=2026-06-10T23:59:00&owner_email=graph-owner%40example.test';

        $view = $this->withOperationalToken($token, 'calendar_global')
            ->getJson('/api/calendar-view?'.$query)
            ->assertOk();
        $this->assertContains($event['event_id'], array_column($view->json('data.items'), 'id'));

        $events = $this->withOperationalToken($token, 'calendar_global')
            ->getJson('/api/events?'.$query)
            ->assertOk();
        $this->assertContains($event['event_id'], array_column($events->json('data.items'), 'id'));
    }

    public function test_home_office_and_calendar_global_have_same_profile_read_result(): void
    {
        $own = $this->seedEvent('leader@example.test', 'team-a', 'sector-a');
        $team = $this->seedEvent('team-peer@example.test', 'team-a', 'sector-b');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b');

        $homeToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read');
        $calendarGlobalToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_read', 'calendar-global-user-token', 'calendar_global');

        $homeIds = array_column($this->withOperationalToken($homeToken, 'home_office')->getJson('/api/events')->assertOk()->json('data.items'), 'id');
        $calendarGlobalIds = array_column($this->withOperationalToken($calendarGlobalToken, 'calendar_global')->getJson('/api/events')->assertOk()->json('data.items'), 'id');

        $this->assertContains($own['event_id'], $homeIds);
        $this->assertContains($team['event_id'], $homeIds);
        $this->assertNotContains($outside['event_id'], $homeIds);
        $this->assertSame($homeIds, $calendarGlobalIds);
    }

    public function test_source_system_query_does_not_expand_profile_scope(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only');
        $outside = $this->seedEvent('outside@example.test', 'team-b', 'sector-b', 'calendar_global');

        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events?source_system=calendar_global')
            ->assertOk()
            ->assertJsonMissing(['id' => $outside['event_id']]);
    }

    public function test_trusted_application_requires_read_grant_for_read_routes(): void
    {
        $allowed = $this->trustedApplicationToken('home_office', ['events.read'], ['events.read']);
        $this->withOperationalToken($allowed, 'home_office')->getJson('/api/events')->assertOk();

        $blocked = $this->trustedApplicationToken('calendar_global', ['events.write'], ['events.create']);
        $this->withOperationalToken($blocked, 'calendar_global')
            ->getJson('/api/events')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_SCOPE_REQUIRED');
    }

    public function test_operational_routes_accept_new_consumer_source_system_when_scopes_match(): void
    {
        $token = $this->trustedApplicationToken('external_partner', ['events.read'], ['events.read']);

        $this->withOperationalToken($token, 'external_partner')
            ->getJson('/api/events')
            ->assertOk();
    }

    public function test_new_consumer_can_create_home_office_event_with_free_show_as(): void
    {
        $token = $this->trustedApplicationToken('external_partner', ['events.write', 'sync.admin'], ['events.create']);
        $accountId = $this->persistCalendarAccount('external.owner@example.test', 'team-a', 'sector-a');

        $response = $this->withOperationalToken($token, 'external_partner')
            ->postJson('/api/events', [
                'calendar_account_id' => $accountId,
                'owner_email' => 'external.owner@example.test',
                'event_type' => 'home_office',
                'title' => 'External partner presence',
                'starts_at' => '2026-04-08T10:00:00Z',
                'ends_at' => '2026-04-08T18:00:00Z',
                'timezone' => 'UTC',
                'is_all_day' => false,
                'show_as' => 'free',
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_system', 'external_partner')
            ->assertJsonPath('data.event_type', 'home_office')
            ->assertJsonPath('data.show_as', 'free');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $response->json('data.id'),
            'source_system' => 'external_partner',
            'event_type' => 'home_office',
            'show_as' => 'free',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_home_office_create',
            'source_system' => 'external_partner',
            'payload->event_id' => $response->json('data.id'),
        ]);
    }

    public function test_write_routes_are_now_on_operational_auth(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events', [
                'calendar_account_id' => $accountId,
                'owner_email' => 'leader@example.test',
                'event_type' => 'personal_event',
                'title' => 'Operational migrated write route',
                'starts_at' => '2026-04-08T10:00:00Z',
                'ends_at' => '2026-04-08T11:00:00Z',
                'timezone' => 'UTC',
                'is_all_day' => false,
            ])
            ->assertCreated();
    }

    private function trustedApplicationUserToken(
        string $email,
        string $profile,
        string $userToken = 'valid-user-token',
        string $sourceSystem = 'home_office',
    ): string {
        $credential = $this->persistConsumerWithCredential($sourceSystem, ['events.read', 'sync.read'], ['events.read', 'sync.read']);
        $claims = $this->claims($email, $userToken);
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
    private function seedEvent(
        string $ownerEmail,
        string $teamCode,
        string $sectorCode,
        string $sourceSystem = 'calendar_global',
        string $startsAt = '2026-04-08T10:00:00+00:00',
        string $endsAt = '2026-04-08T11:00:00+00:00',
    ): array
    {
        $accountId = $this->persistCalendarAccount($ownerEmail, $teamCode, $sectorCode);
        $eventId = (string) Str::uuid();
        $now = now();

        $event = [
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
            'authority' => 'internal_optional_publication',
            'source_system' => $sourceSystem,
            'title' => 'Operational read '.$ownerEmail,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => 'operational-read-'.(string) Str::uuid(),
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
        ];

        DB::table('calendar_events')->insert($event);
        DB::table('calendar_event_read_models')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'calendar_account_id' => $accountId,
            'provider_event_id' => null,
            'owner_email' => mb_strtolower($ownerEmail),
            'team_code' => $teamCode,
            'team_name' => 'Team '.$teamCode,
            'sector_code' => $sectorCode,
            'sector_name' => 'Sector '.$sectorCode,
            'leader_email' => null,
            'organization_resolution_status' => 'resolved',
            'event_type' => 'personal_event',
            'authority' => 'internal_optional_publication',
            'source_system' => $sourceSystem,
            'title' => 'Operational read '.$ownerEmail,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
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
            'deleted_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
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
            if (! DB::table('api_consumer_scopes')->where('consumer_id', $consumerUuid)->where('scope', $scope)->exists()) {
                DB::table('api_consumer_scopes')->insert([
                    'id' => (string) Str::uuid(),
                    'consumer_id' => $consumerUuid,
                    'scope' => $scope,
                    'created_at' => now(),
                ]);
            }
        }

        foreach ($operations as $operation) {
            if (! DB::table('api_consumer_operations')->where('consumer_id', $consumerUuid)->where('operation', $operation)->exists()) {
                DB::table('api_consumer_operations')->insert([
                    'id' => (string) Str::uuid(),
                    'consumer_id' => $consumerUuid,
                    'operation' => $operation,
                    'created_at' => now(),
                ]);
            }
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

    private function claims(string $email, string $token): EntraUserClaims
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
