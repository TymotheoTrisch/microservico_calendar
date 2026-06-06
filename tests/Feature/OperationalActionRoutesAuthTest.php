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

class OperationalActionRoutesAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_action_routes_accept_trusted_application_user_token_and_keep_calendar_global_job_source(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationUserToken('owner@example.test', 'own_read_write');
        $respondEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', 'graph-respond');
        $cancelEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'organizer', 'graph-cancel');
        $forwardEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'organizer', 'graph-forward');
        $forwardAttendees = DB::table('calendar_events')->where('id', $forwardEvent['event_id'])->value('attendees');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$respondEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_respond');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$cancelEvent['event_id'].'/cancel', ['comment' => 'Cancel'])
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_cancel');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$forwardEvent['event_id'].'/forward', [
                'recipients' => [['email' => 'forwarded@example.test']],
            ])
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_forward');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_respond',
            'source_system' => 'calendar_global',
            'calendar_account_id' => $respondEvent['account_id'],
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_cancel',
            'source_system' => 'calendar_global',
            'calendar_account_id' => $cancelEvent['account_id'],
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_forward',
            'source_system' => 'calendar_global',
            'calendar_account_id' => $forwardEvent['account_id'],
        ]);
        $this->assertSame($forwardAttendees, DB::table('calendar_events')->where('id', $forwardEvent['event_id'])->value('attendees'));
    }

    public function test_local_invalid_token_does_not_fall_back_for_action_routes(): void
    {
        $this->withOperationalToken(str_repeat('a', 96), 'home_office')
            ->postJson('/api/events/'.(string) Str::uuid().'/respond', ['action' => 'accept'])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_legacy_m2m_token_is_rejected_for_action_routes(): void
    {
        $event = $this->seedActionEvent('legacy@example.test', 'team-a', 'sector-a', 'attendee', 'graph-legacy');

        $this->withOperationalToken('legacy-entra-m2m-jwt', 'calendar_global')
            ->postJson('/api/events/'.$event['event_id'].'/respond', ['action' => 'accept'])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_SESSION_TOKEN_INVALID');
    }

    public function test_x_source_system_divergence_returns_403_for_action_routes(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationUserToken('owner@example.test', 'own_read_write');
        $event = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', 'graph-mismatch');

        $this->withOperationalToken($token, 'calendar_global')
            ->postJson('/api/events/'.$event['event_id'].'/respond', ['action' => 'accept'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_SOURCE_SYSTEM_MISMATCH');
    }

    public function test_action_routes_respect_write_profile_scope_before_creating_jobs(): void
    {
        Queue::fake();
        $ownReadOnlyToken = $this->trustedApplicationUserToken('owner@example.test', 'own_read_only', 'read-only-actions');
        $ownWriteToken = $this->trustedApplicationUserToken('owner@example.test', 'own_read_write', 'own-write-actions');
        $ownEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', 'graph-own');
        $outsideEvent = $this->seedActionEvent('outside@example.test', 'team-b', 'sector-b', 'attendee', 'graph-outside');
        $jobsBefore = DB::table('sync_jobs')->count();

        $this->withOperationalToken($ownReadOnlyToken, 'home_office')
            ->postJson('/api/events/'.$ownEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertForbidden();

        $this->withOperationalToken($ownWriteToken, 'home_office')
            ->postJson('/api/events/'.$outsideEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertForbidden();

        $this->assertSame($jobsBefore, DB::table('sync_jobs')->count());
    }

    public function test_trusted_application_local_token_is_blocked_for_actions_without_explicit_technical_grant(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationToken(
            'home_office',
            ['events.respond', 'events.cancel', 'events.forward'],
            ['events.respond', 'events.cancel', 'events.forward'],
        );
        $event = $this->seedActionEvent('technical@example.test', 'team-a', 'sector-a', 'attendee', 'graph-technical');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$event['event_id'].'/respond', ['action' => 'accept'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');
    }

    public function test_graph_functional_rules_still_block_invalid_action_attempts(): void
    {
        Queue::fake();
        $token = $this->trustedApplicationUserToken('owner@example.test', 'own_read_write');
        $organizerEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'organizer', 'graph-organizer');
        $noLinkEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', null);
        $noResponseEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', 'graph-no-response', [
            'response_requested' => false,
        ]);
        $noProposalEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', 'graph-no-proposal', [
            'allow_new_time_proposals' => false,
        ]);
        $attendeeEvent = $this->seedActionEvent('owner@example.test', 'team-a', 'sector-a', 'attendee', 'graph-attendee');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$organizerEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'The event organizer cannot respond to their own event.');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$noLinkEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'The event does not have an active Microsoft Graph link.');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$noResponseEvent['event_id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'This event is not requesting attendee responses.');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$noProposalEvent['event_id'].'/respond', [
                'action' => 'tentative',
                'proposed_new_time' => [
                    'starts_at' => '2026-04-09T15:00:00Z',
                    'ends_at' => '2026-04-09T16:00:00Z',
                    'timezone' => 'UTC',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.proposed_new_time.0', 'Proposed new time is not allowed for this event.');

        $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$attendeeEvent['event_id'].'/cancel', ['comment' => 'Cancel'])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'Only the event organizer can cancel this event.');

        $duplicateResponse = $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$organizerEvent['event_id'].'/forward', [
                'recipients' => [
                    ['email' => 'duplicate@example.test'],
                    ['email' => 'DUPLICATE@example.test'],
                ],
            ])
            ->assertUnprocessable();
        $this->assertSame(
            'Forward recipients must not contain duplicate emails.',
            $duplicateResponse->json('details')['recipients.1.email'][0] ?? null,
        );

        $ownerRecipientResponse = $this->withOperationalToken($token, 'home_office')
            ->postJson('/api/events/'.$organizerEvent['event_id'].'/forward', [
                'recipients' => [['email' => 'OWNER@example.test']],
            ])
            ->assertUnprocessable();
        $this->assertSame(
            'Forward recipients must not include the calendar account owner.',
            $ownerRecipientResponse->json('details')['recipients.0.email'][0] ?? null,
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
            ['events.read', 'events.write', 'events.respond', 'events.cancel', 'events.forward', 'sync.read'],
            ['events.read', 'events.create', 'events.update', 'events.delete', 'events.respond', 'events.cancel', 'events.forward', 'sync.read'],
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
     * @param  array<string, mixed>  $metadataOverrides
     * @return array{event_id: string, account_id: string}
     */
    private function seedActionEvent(
        string $ownerEmail,
        string $teamCode,
        string $sectorCode,
        string $role,
        ?string $providerEventId,
        array $metadataOverrides = [],
    ): array {
        $owner = mb_strtolower($ownerEmail);
        $accountId = $this->persistCalendarAccount($owner, $teamCode, $sectorCode);
        $eventId = (string) Str::uuid();
        $metadata = array_replace([
            'response_requested' => true,
            'allow_new_time_proposals' => true,
            'organizer' => [
                'email' => $role === 'organizer' ? $owner : 'organizer@example.test',
                'name' => 'Organizer',
            ],
            'is_organizer' => $role === 'organizer',
        ], $metadataOverrides);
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
            'title' => 'Operational action '.$owner,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => 'operational-action-'.(string) Str::uuid(),
            'external_reference' => 'external-'.(string) Str::uuid(),
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'location' => null,
            'locations' => null,
            'attendees' => json_encode($attendees, JSON_THROW_ON_ERROR),
            'response_requested' => (bool) ($metadata['response_requested'] ?? true),
            'allow_new_time_proposals' => (bool) ($metadata['allow_new_time_proposals'] ?? true),
            'hide_attendees' => false,
            'importance' => 'normal',
            'sensitivity' => 'normal',
            'show_as' => 'busy',
            'is_online_meeting' => false,
            'online_meeting_provider' => 'unknown',
            'online_meeting' => null,
            'recurrence' => null,
            'response_status' => null,
            'organizer' => json_encode($metadata['organizer'], JSON_THROW_ON_ERROR),
            'is_organizer' => (bool) ($metadata['is_organizer'] ?? false),
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);

        if ($providerEventId !== null) {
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
        }

        return ['event_id' => $eventId, 'account_id' => $accountId];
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
            name: 'Owner Test',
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
