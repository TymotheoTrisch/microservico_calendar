<?php

namespace Tests\Feature;

use App\Application\Auth\DTOs\EntraUserClaims;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Security\AppEntraUserTokenValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalLegacyDisabledModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_routes_work_with_local_user_token(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');
        $event = $this->seedEvent('leader@example.test', 'team-a', 'sector-a', $accountId);
        $respondEvent = $this->seedActionEvent('leader@example.test', 'team-a', 'sector-a', 'attendee', 'graph-respond-disabled');
        $cancelEvent = $this->seedActionEvent('leader@example.test', 'team-a', 'sector-a', 'organizer', 'graph-cancel-disabled');
        $forwardEvent = $this->seedActionEvent('leader@example.test', 'team-a', 'sector-a', 'organizer', 'graph-forward-disabled');

        $this->withOperationalToken($token, 'home_office')->getJson('/api/events')->assertOk();
        $this->withOperationalToken($token, 'home_office')->getJson('/api/events/'.$event['event_id'])->assertOk();
        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00Z&ends_at=2026-04-09T00:00:00Z')
            ->assertOk();
        $this->withOperationalToken($token, 'home_office')->getJson('/api/sync-status')->assertOk();

        $createdId = (string) $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events', $this->eventPayload($accountId, 'leader@example.test', 'legacy-disabled-create'))
            ->assertCreated()
            ->json('data.id');
        $this->withOperationalToken($token, 'home_office')
            ->patchJson('/api/events/'.$createdId, ['title' => 'Updated with local token'])
            ->assertOk();
        $this->withOperationalToken($token, 'home_office')
            ->deleteJson('/api/events/'.$createdId)
            ->assertNoContent();

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$respondEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertAccepted();
        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$cancelEvent['event_id'].'/cancel', ['comment' => 'Cancel'])
            ->assertAccepted();
        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$forwardEvent['event_id'].'/forward', [
                'recipients' => [['email' => 'forwarded@example.test']],
            ])
            ->assertAccepted();
        $this->withOperationalToken($token, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertOk();
        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertAccepted();
    }

    public function test_legacy_m2m_is_rejected_without_blocking_public_health_or_admin_auth_boundary(): void
    {
        $this->withOperationalToken('legacy-entra-m2m-jwt', 'calendar_global')
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');

        $this->withOperationalToken('legacy-entra-m2m-jwt', 'calendar_global')
            ->postJson('/api/sync/accounts/'.(string) Str::uuid().'/full')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');

        $this->getJson('/api/events')->assertUnauthorized();
        $this->getJson('/api/health/live')->assertOk();
        $this->getJson('/api/health/ready')->assertOk();
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
    }

    public function test_home_office_and_calendar_global_have_equivalent_user_permissions_when_legacy_is_disabled(): void
    {
        $own = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');
        $team = $this->persistCalendarAccount('team-peer@example.test', 'team-a', 'sector-b');
        $outside = $this->persistCalendarAccount('outside@example.test', 'team-b', 'sector-b');

        foreach (['home_office' => 'home-read-only', 'calendar_global' => 'calendar-read-only'] as $sourceSystem => $assertionToken) {
            $readOnlyToken = $this->trustedApplicationUserToken('leader@example.test', 'own_read_only', $assertionToken, $sourceSystem);
            $this->withOperationalToken($readOnlyToken, $sourceSystem)
                ->postJson('/api/events', $this->eventPayload($team, 'team-peer@example.test', $sourceSystem.'-read-only'))
                ->assertForbidden();
        }

        foreach (['home_office' => 'home-team-write', 'calendar_global' => 'calendar-team-write'] as $sourceSystem => $assertionToken) {
            $writeToken = $this->trustedApplicationUserToken('leader@example.test', 'own_write_team_sector_write', $assertionToken, $sourceSystem);
            $this->withOperationalToken($writeToken, $sourceSystem)
                ->postJson('/api/events', $this->eventPayload($team, 'team-peer@example.test', $sourceSystem.'-team'))
                ->assertCreated();
            $this->withOperationalToken($writeToken, $sourceSystem)
                ->postJson('/api/events', $this->eventPayload($outside, 'outside@example.test', $sourceSystem.'-outside'))
                ->assertForbidden();
            $this->withOperationalToken($writeToken, $sourceSystem === 'home_office' ? 'calendar_global' : 'home_office')
                ->postJson('/api/events', $this->eventPayload($own, 'leader@example.test', $sourceSystem.'-mismatch'))
                ->assertForbidden()
                ->assertJsonPath('error_code', 'APP_AUTH_SOURCE_SYSTEM_MISMATCH');
        }
    }

    public function test_trusted_application_remains_technical_and_restricted_when_legacy_is_disabled(): void
    {
        $accountId = $this->persistCalendarAccount('technical@example.test', 'team-a', 'sector-a');
        $event = $this->seedEvent('technical@example.test', 'team-a', 'sector-a', $accountId);
        $blockedWrite = $this->trustedApplicationToken('home_office', ['events.write'], ['events.create', 'events.update', 'events.delete']);

        $this->withOperationalToken($blockedWrite, 'home_office')
            ->postJson('/api/events', $this->eventPayload($accountId, 'technical@example.test', 'technical-create'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');

        $blockedSync = $this->trustedApplicationToken('home_office', ['sync.admin'], ['sync.full']);
        $this->withOperationalToken($blockedSync, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/full')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');

        $blockedTelemetry = $this->trustedApplicationToken('home_office', ['sync.read'], ['sync.read']);
        $this->withOperationalToken($blockedTelemetry, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');

        $allowedTelemetry = $this->trustedApplicationToken('home_office', ['sync.read'], ['sync.read', 'telemetry.read']);
        $this->withOperationalToken($allowedTelemetry, 'home_office')
            ->getJson('/api/events/'.$event['event_id'].'/telemetry')
            ->assertOk();
    }

    public function test_operational_audit_context_is_present_and_sanitized_when_legacy_is_disabled(): void
    {
        $token = $this->trustedApplicationUserToken('leader@example.test', 'own_read_write');
        $accountId = $this->persistCalendarAccount('leader@example.test', 'team-a', 'sector-a');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/sync/accounts/'.$accountId.'/incremental')
            ->assertAccepted();

        $auditLog = DB::table('audit_logs')
            ->where('operation_type', 'consumer_request_authorization')
            ->latest('created_at')
            ->first(['request_id', 'metadata']);

        $this->assertNotNull($auditLog);
        $this->assertNotEmpty($auditLog->request_id ?? null);
        $this->assertIsString($auditLog->metadata);
        $decoded = json_decode($auditLog->metadata, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('trusted_application_user', $decoded['auth_mode'] ?? null);
        $this->assertSame('calendar_account', $decoded['subject_type'] ?? null);
        $this->assertNotEmpty($decoded['api_consumer_id'] ?? null);
        $this->assertSame('home_office', $decoded['consumer_id'] ?? null);
        $this->assertSame('home_office', $decoded['source_system'] ?? null);
        $this->assertNotEmpty($decoded['actor_calendar_account_id'] ?? null);
        $this->assertSame('leader@example.test', $decoded['actor_owner_email'] ?? null);
        $this->assertSame($accountId, $decoded['target']['target_calendar_account_id'] ?? null);
        $this->assertSame('leader@example.test', $decoded['target']['target_owner_email'] ?? null);
        $this->assertSame('sync.incremental', $decoded['operation'] ?? null);

        $encoded = json_encode($decoded, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $encoded);
        $this->assertStringNotContainsString('Authorization', $encoded);
        $this->assertStringNotContainsString('client_secret', $encoded);
        $this->assertStringNotContainsString('secret_hash', $encoded);
        $this->assertStringNotContainsString('token_hash', $encoded);
        $this->assertStringNotContainsString('microsoft_token', $encoded);
    }

    private function trustedApplicationUserToken(
        string $email,
        string $profile,
        string $userToken = 'valid-user-token',
        string $sourceSystem = 'home_office',
    ): string {
        $credential = $this->persistConsumerWithCredential($sourceSystem);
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
     * @param  array<int, string>|null  $scopes
     * @param  array<int, string>|null  $operations
     * @return array{credential_id: string, secret: string}
     */
    private function persistConsumerWithCredential(
        string $consumerId,
        ?array $scopes = null,
        ?array $operations = null,
    ): array {
        $scopes ??= ['events.read', 'events.write', 'events.respond', 'events.cancel', 'events.forward', 'sync.read', 'sync.admin'];
        $operations ??= [
            'events.read',
            'events.create',
            'events.update',
            'events.delete',
            'events.respond',
            'events.cancel',
            'events.forward',
            'sync.read',
            'telemetry.read',
            'sync.full',
            'sync.incremental',
            'sync.range',
            'sync.recover',
            'sync.account.archive',
            'sync.job.reprocess',
        ];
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
            DB::table('calendar_accounts')->where('id', $existing)->update([
                'team_code' => $teamCode,
                'sector_code' => $sectorCode,
                'calendar_access_profile_id' => $profile !== null ? DB::table('admin_calendar_access_profiles')->where('code', $profile)->value('id') : DB::raw('calendar_access_profile_id'),
                'entra_object_id' => $claims?->objectId ?? DB::raw('entra_object_id'),
                'entra_tenant_id' => $claims?->tenantId ?? DB::raw('entra_tenant_id'),
                'updated_at' => now(),
            ]);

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
     * @return array{event_id: string, account_id: string}
     */
    private function seedEvent(
        string $ownerEmail,
        string $teamCode,
        string $sectorCode,
        ?string $accountId = null,
    ): array {
        $accountId ??= $this->persistCalendarAccount($ownerEmail, $teamCode, $sectorCode);
        $eventId = (string) Str::uuid();
        $now = now();
        $eventData = [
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
            'title' => 'Legacy disabled '.$ownerEmail,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => 'legacy-disabled-'.(string) Str::uuid(),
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

        DB::table('calendar_events')->insert($eventData);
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
            'authority' => 'external_source',
            'source_system' => 'calendar_global',
            'title' => 'Legacy disabled '.$ownerEmail,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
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

    /**
     * @return array{event_id: string, account_id: string}
     */
    private function seedActionEvent(
        string $ownerEmail,
        string $teamCode,
        string $sectorCode,
        string $role,
        string $providerEventId,
    ): array {
        $owner = mb_strtolower($ownerEmail);
        $accountId = $this->persistCalendarAccount($owner, $teamCode, $sectorCode);
        $eventId = (string) Str::uuid();
        $organizerEmail = $role === 'organizer' ? $owner : 'organizer@example.test';
        $attendees = $role === 'attendee'
            ? [['email' => $owner, 'name' => 'Owner', 'type' => 'required']]
            : [['email' => 'guest@example.test', 'name' => 'Guest', 'type' => 'required']];

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => $owner,
            'team_code' => $teamCode,
            'team_name' => 'Team '.$teamCode,
            'sector_code' => $sectorCode,
            'sector_name' => 'Sector '.$sectorCode,
            'leader_email' => null,
            'organization_resolution_status' => 'resolved',
            'event_type' => 'personal_event',
            'authority' => 'external_source',
            'source_system' => 'calendar_global',
            'title' => 'Legacy disabled action '.$owner,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => 'legacy-disabled-action-'.(string) Str::uuid(),
            'external_reference' => 'external-'.(string) Str::uuid(),
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'location' => null,
            'locations' => null,
            'attendees' => json_encode($attendees, JSON_THROW_ON_ERROR),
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
            'organizer' => json_encode(['email' => $organizerEmail, 'name' => 'Organizer'], JSON_THROW_ON_ERROR),
            'is_organizer' => $role === 'organizer',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);
        DB::table('event_links')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => $providerEventId,
            'link_status' => 'linked',
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['event_id' => $eventId, 'account_id' => $accountId];
    }

    private function eventPayload(string $calendarAccountId, string $ownerEmail, string $suffix): array
    {
        return [
            'calendar_account_id' => $calendarAccountId,
            'owner_email' => mb_strtolower($ownerEmail),
            'event_type' => 'personal_event',
            'title' => 'Legacy disabled '.$suffix,
            'description' => 'Created with local token while legacy is disabled',
            'starts_at' => '2026-04-08T10:00:00Z',
            'ends_at' => '2026-04-08T11:00:00Z',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'idempotency_key' => 'legacy-disabled-'.$suffix.'-'.(string) Str::uuid(),
        ];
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
            name: 'Legacy Disabled Test',
            rawClaims: [
                'oid' => $objectId,
                'tid' => 'tenant-id',
                'preferred_username' => mb_strtolower($email),
            ],
        );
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
