<?php

namespace Tests\Feature;

use App\Application\Contracts\EntraGroupMemberProviderInterface;
use App\Application\Contracts\EntraUserGroupProviderInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsumerResourceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->appendPartnerConsumer([
            'allow_all_accounts' => false,
            'allowed_owner_emails' => ['allowed.owner@example.test'],
            'allowed_team_codes' => ['team-allowed'],
            'allowed_sector_codes' => ['sector-allowed'],
            'allowed_event_sources' => ['calendar_global'],
            'allowed_operations' => [
                'events.create',
                'events.read',
                'events.update',
                'events.delete',
                'events.respond',
                'events.cancel',
                'events.forward',
                'sync.read',
                'telemetry.read',
            ],
        ]);
    }

    public function test_consumer_authorized_by_owner_creates_event_for_that_owner(): void
    {
        Queue::fake();
        $this->createCalendarAccount('allowed.owner@example.test', 'calendar_global');

        $this
            ->withHeaders($this->partnerHeaders())
            ->postJson('/api/events', $this->eventPayload('allowed.owner@example.test'))
            ->assertCreated()
            ->assertJsonPath('data.owner_email', 'allowed.owner@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'owner_email' => 'allowed.owner@example.test',
        ]);
    }

    public function test_consumer_not_authorized_by_owner_cannot_create_event_and_does_not_bootstrap_account(): void
    {
        Queue::fake();
        $this->createCalendarAccount('blocked.owner@example.test', 'calendar_global');

        $this
            ->withHeaders($this->partnerHeaders())
            ->postJson('/api/events', $this->eventPayload('blocked.owner@example.test'))
            ->assertForbidden();

        $this->assertDatabaseHas('calendar_accounts', [
            'owner_email' => 'blocked.owner@example.test',
        ]);
        $this->assertDatabaseCount('calendar_events', 0);
    }

    public function test_consumer_authorized_by_team_can_update_event_from_that_team(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('team.owner@example.test', 'team-allowed', null);
        $this->linkEvent($event['id']);

        $this
            ->withHeaders($this->partnerHeaders())
            ->patchJson('/api/events/'.$event['id'], ['title' => 'Updated by team grant'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated by team grant');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Updated by team grant',
        ]);
    }

    public function test_consumer_without_matching_team_cannot_update_event(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('other.team@example.test', 'team-blocked', null);
        $this->linkEvent($event['id']);

        $this
            ->withHeaders($this->partnerHeaders())
            ->patchJson('/api/events/'.$event['id'], ['title' => 'Should not persist'])
            ->assertForbidden();

        $this->assertDatabaseMissing('calendar_events', [
            'id' => $event['id'],
            'title' => 'Should not persist',
        ]);
    }

    public function test_consumer_cannot_access_event_from_disallowed_source(): void
    {
        Queue::fake();
        $this->createCalendarAccount('allowed.owner@example.test', 'home_office');
        $event = $this
            ->withHeaders($this->homeOfficeHeaders())
            ->postJson('/api/events', [
                'owner_email' => 'allowed.owner@example.test',
                'event_type' => 'home_office',
                'title' => 'Home Office out of source',
                'starts_at' => '2026-04-08T09:00:00-03:00',
                'ends_at' => '2026-04-08T18:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
                'is_all_day' => false,
                'external_reference' => 'home-source-'.(string) Str::uuid(),
                'idempotency_key' => 'home-source-'.(string) Str::uuid(),
            ])
            ->assertCreated()
            ->json('data');

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertNotFound();
    }

    public function test_patch_outside_scope_blocks_before_changing_database(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('blocked.patch@example.test', 'team-blocked', null);
        $this->linkEvent($event['id']);

        $this
            ->withHeaders($this->partnerHeaders())
            ->patchJson('/api/events/'.$event['id'], ['title' => 'Blocked patch'])
            ->assertForbidden();

        $this->assertDatabaseMissing('calendar_events', [
            'id' => $event['id'],
            'title' => 'Blocked patch',
        ]);
    }

    public function test_delete_outside_scope_blocks_before_creating_job(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('blocked.delete@example.test', 'team-blocked', null);
        $this->linkEvent($event['id']);
        $jobsBefore = DB::table('sync_jobs')->count();

        $this
            ->withHeaders($this->partnerHeaders())
            ->deleteJson('/api/events/'.$event['id'])
            ->assertForbidden();

        $this->assertSame($jobsBefore, DB::table('sync_jobs')->count());
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
    }

    public function test_respond_cancel_and_forward_outside_scope_block_before_creating_jobs(): void
    {
        Queue::fake();
        $respondEvent = $this->createActionEvent('respond.blocked@example.test', 'team-blocked', 'attendee');
        $cancelEvent = $this->createActionEvent('cancel.blocked@example.test', 'team-blocked', 'organizer');
        $forwardEvent = $this->createActionEvent('forward.blocked@example.test', 'team-blocked', 'organizer');
        $jobsBefore = DB::table('sync_jobs')->count();

        $this
            ->withHeaders($this->partnerHeaders())
            ->postJson('/api/events/'.$respondEvent['id'].'/respond', ['action' => 'accept'])
            ->assertForbidden();

        $this
            ->withHeaders($this->partnerHeaders())
            ->postJson('/api/events/'.$cancelEvent['id'].'/cancel', ['comment' => 'Cancel'])
            ->assertForbidden();

        $this
            ->withHeaders($this->partnerHeaders())
            ->postJson('/api/events/'.$forwardEvent['id'].'/forward', [
                'recipients' => [['email' => 'recipient@example.test']],
            ])
            ->assertForbidden();

        $this->assertSame($jobsBefore, DB::table('sync_jobs')->count());
    }

    public function test_get_event_by_id_outside_scope_does_not_reveal_data(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('blocked.read@example.test', 'team-blocked', null);

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertNotFound()
            ->assertJsonMissing(['title' => 'Resource authorization event']);
    }

    public function test_telemetry_outside_scope_does_not_reveal_data(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('blocked.telemetry@example.test', 'team-blocked', null);
        $this->linkEvent($event['id']);

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertNotFound()
            ->assertJsonMissing(['title' => 'Resource authorization event']);
    }

    public function test_consumer_with_allow_all_accounts_preserves_existing_behavior(): void
    {
        Queue::fake();
        $event = $this->createEventWithOrganization('allow.all@example.test', 'team-any', null);
        $this->linkEvent($event['id']);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], ['title' => 'Allow all updated'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Allow all updated');
    }

    public function test_consumer_with_owner_grant_lists_only_that_owner(): void
    {
        $allowed = $this->createEventWithOrganization('allowed.owner@example.test', 'team-blocked', null);
        $blocked = $this->createEventWithOrganization('other.owner@example.test', 'team-blocked', null);

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $allowed['id'])
            ->assertJsonMissing(['id' => $blocked['id']]);
    }

    public function test_consumer_with_team_grant_lists_only_that_team(): void
    {
        $allowed = $this->createEventWithOrganization('team.allowed@example.test', 'team-allowed', null);
        $blocked = $this->createEventWithOrganization('team.blocked@example.test', 'team-blocked', null);

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events?team_code=TEAM-ALLOWED')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $allowed['id'])
            ->assertJsonMissing(['id' => $blocked['id']]);
    }

    public function test_consumer_with_sector_grant_lists_only_that_sector(): void
    {
        $allowed = $this->createEventWithOrganization('sector.allowed@example.test', 'team-blocked', 'sector-allowed');
        $blocked = $this->createEventWithOrganization('sector.blocked@example.test', 'team-blocked', 'sector-blocked');

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events?sector_code=SECTOR-ALLOWED')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $allowed['id'])
            ->assertJsonMissing(['id' => $blocked['id']]);
    }

    public function test_consumer_without_grants_and_without_allow_all_receives_empty_listing(): void
    {
        $event = $this->createEventWithOrganization('nogrants.visible.to.admin@example.test', 'team-allowed', 'sector-allowed');
        $this->appendNoGrantsConsumer();

        $this
            ->withHeaders($this->noGrantsHeaders())
            ->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonMissing(['id' => $event['id']]);
    }

    public function test_consumer_with_allow_all_accounts_keeps_broad_listing(): void
    {
        $first = $this->createEventWithOrganization('allow.all.first@example.test', 'team-a', null);
        $second = $this->createEventWithOrganization('allow.all.second@example.test', 'team-b', null);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($first['id'], $ids);
        $this->assertContains($second['id'], $ids);
    }

    public function test_query_string_attempting_another_owner_does_not_leak_data(): void
    {
        $this->createEventWithOrganization('allowed.owner@example.test', 'team-blocked', null);
        $blocked = $this->createEventWithOrganization('blocked.query@example.test', 'team-blocked', null);

        $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/events?owner_email=blocked.query@example.test')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonMissing(['id' => $blocked['id']]);
    }

    public function test_calendar_view_respects_consumer_read_constraints(): void
    {
        $allowed = $this->createEventWithOrganization('allowed.owner@example.test', 'team-blocked', null);
        $blocked = $this->createEventWithOrganization('blocked.view@example.test', 'team-blocked', null);

        $response = $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($allowed['id'], $ids);
        $this->assertNotContains($blocked['id'], $ids);
    }

    public function test_sync_status_respects_consumer_read_constraints(): void
    {
        $allowed = $this->createEventWithOrganization('allowed.owner@example.test', 'team-blocked', null);
        $blocked = $this->createEventWithOrganization('blocked.sync-status@example.test', 'team-blocked', null);

        $response = $this
            ->withHeaders($this->partnerHeaders())
            ->getJson('/api/sync-status')
            ->assertOk();

        $accountIds = array_column($response->json('data.account_statuses'), 'calendar_account_id');
        $this->assertContains($allowed['calendar_account_id'], $accountIds);
        $this->assertNotContains($blocked['calendar_account_id'], $accountIds);
    }

    public function test_get_list_routes_do_not_call_graph_or_entra_providers(): void
    {
        $this->createEventWithOrganization('allowed.owner@example.test', 'team-blocked', null);
        $this->mock(GraphEventProviderInterface::class, function ($mock): void {
            $mock->shouldNotReceive('createAllDayEvent');
            $mock->shouldNotReceive('updateEvent');
            $mock->shouldNotReceive('deleteEvent');
            $mock->shouldNotReceive('getEvent');
            $mock->shouldNotReceive('listEventsByRange');
            $mock->shouldNotReceive('listDeltaEvents');
        });
        $this->mock(EntraUserGroupProviderInterface::class, function ($mock): void {
            $mock->shouldNotReceive('groupsForUser');
        });
        $this->mock(EntraGroupMemberProviderInterface::class, function ($mock): void {
            $mock->shouldNotReceive('members');
        });

        $this->withHeaders($this->partnerHeaders())->getJson('/api/events')->assertOk();
        $this->withHeaders($this->partnerHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00')
            ->assertOk();
        $this->withHeaders($this->partnerHeaders())->getJson('/api/sync-status')->assertOk();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function appendPartnerConsumer(array $overrides): void
    {
        $consumers = config('internal_auth.consumers');
        $consumers['partner_x'] = [
            'consumer_id' => 'partner_x',
            'entra_app_id' => 'partner-resource-app-id',
            'source_system' => 'calendar_global',
            'enabled' => true,
            'scopes' => [
                'events.read',
                'events.write',
                'events.respond',
                'events.cancel',
                'events.forward',
                'sync.read',
            ],
            'capabilities' => ['organization_override' => true],
            'allowed_ips' => [],
            'allowed_cidrs' => [],
            ...$overrides,
        ];

        config()->set('internal_auth.consumers', $consumers);
    }

    private function appendNoGrantsConsumer(): void
    {
        $consumers = config('internal_auth.consumers');
        $consumers['no_grants'] = [
            'consumer_id' => 'no_grants',
            'entra_app_id' => 'no-grants-resource-app-id',
            'source_system' => 'calendar_global',
            'enabled' => true,
            'scopes' => ['events.read', 'sync.read'],
            'capabilities' => ['organization_override' => false],
            'allowed_ips' => [],
            'allowed_cidrs' => [],
            'allow_all_accounts' => false,
            'allowed_owner_emails' => [],
            'allowed_team_codes' => [],
            'allowed_sector_codes' => [],
            'allowed_event_sources' => ['calendar_global'],
            'allowed_operations' => ['events.read'],
        ];

        config()->set('internal_auth.consumers', $consumers);
    }

    /**
     * @return array<string, string>
     */
    private function partnerHeaders(): array
    {
        return $this->operationalHeadersForConsumer('partner_x');
    }

    /**
     * @return array<string, string>
     */
    private function noGrantsHeaders(): array
    {
        return $this->operationalHeadersForConsumer('no_grants');
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(string $ownerEmail): array
    {
        return [
            'owner_email' => $ownerEmail,
            'event_type' => 'personal_event',
            'title' => 'Resource authorization event',
            'starts_at' => '2026-04-08T10:00:00-03:00',
            'ends_at' => '2026-04-08T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'external_reference' => 'resource-auth-'.(string) Str::uuid(),
            'idempotency_key' => 'resource-auth-'.(string) Str::uuid(),
            'metadata' => [
                'graph_publication_profile' => 'none',
            ],
        ];
    }

    /**
     * @return array{id: string, calendar_account_id: string}
     */
    private function createEventWithOrganization(string $ownerEmail, ?string $teamCode, ?string $sectorCode): array
    {
        $this->createCalendarAccount($ownerEmail, 'calendar_global', $teamCode, $sectorCode);
        $payload = $this->eventPayload($ownerEmail);
        $payload['organization'] = [
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Team '.$teamCode : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Sector '.$sectorCode : null,
        ];

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $payload);

        $response->assertCreated();

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    private function createCalendarAccount(
        string $ownerEmail,
        string $sourceSystem,
        ?string $teamCode = null,
        ?string $sectorCode = null,
    ): void {
        $ownerEmail = mb_strtolower($ownerEmail);

        if (DB::table('calendar_accounts')->where('owner_email', $ownerEmail)->exists()) {
            return;
        }

        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => $sourceSystem,
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Team '.$teamCode : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Sector '.$sectorCode : null,
            'leader_email' => null,
            'external_identifiers' => null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'payload_override',
            'organization_resolved_at' => now(),
            'sync_enabled' => true,
            'panel_access_enabled' => false,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'global_read_write')->value('id'),
            'last_synced_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);
    }

    /**
     * @return array{id: string, calendar_account_id: string}
     */
    private function createActionEvent(string $ownerEmail, string $teamCode, string $role): array
    {
        $event = $this->createEventWithOrganization($ownerEmail, $teamCode, null);
        $owner = mb_strtolower($ownerEmail);
        $metadata = [
            'description_format' => 'text',
            'response_requested' => true,
            'allow_new_time_proposals' => true,
            'organizer' => [
                'email' => $role === 'organizer' ? $owner : 'organizer@example.test',
                'name' => 'Organizer',
            ],
            'is_organizer' => $role === 'organizer',
        ];
        $attendees = $role === 'attendee'
            ? [['email' => $owner, 'name' => 'Owner', 'type' => 'required']]
            : [['email' => 'guest@example.test', 'name' => 'Guest', 'type' => 'required']];

        DB::table('calendar_events')->where('id', $event['id'])->update([
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'organizer' => json_encode($metadata['organizer'], JSON_THROW_ON_ERROR),
            'is_organizer' => $role === 'organizer',
            'attendees' => json_encode($attendees, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
        $this->linkEvent($event['id']);

        return $event;
    }

    private function linkEvent(string $eventId): void
    {
        DB::table('event_links')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-'.(string) Str::uuid(),
            'link_status' => 'linked',
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
