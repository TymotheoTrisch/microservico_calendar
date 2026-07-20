<?php

namespace Tests\Feature;

use App\Application\Contracts\EntraUserGroupProviderInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\DTOs\EntraUserGroup;
use App\Application\Services\CalendarAccountGraphSyncExecutionService;
use App\Application\Services\EntraOrganizationGroupSyncService;
use App\Application\Services\EntraOrganizationResolverService;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Support\Enums\SyncJobType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class EntraOrganizationGroupSyncTest extends TestCase
{
    use RefreshDatabase;

    private FakeEntraUserGroupProvider $groupProvider;
    private FakeGraphEventProviderForOrganizationSync $graphEventProvider;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.entra_organization.auto_resolution_enabled', true);
        config()->set('services.entra_organization.resolution_cache_seconds', 0);
        config()->set('services.entra_organization.group_classification_rules', [
            ['type' => 'team', 'name_prefix' => 'Equipe '],
            ['type' => 'sector', 'name_prefix' => 'Setor '],
        ]);

        $this->groupProvider = new FakeEntraUserGroupProvider();
        $this->graphEventProvider = new FakeGraphEventProviderForOrganizationSync();
        $this->app->instance(EntraUserGroupProviderInterface::class, $this->groupProvider);
        $this->app->instance(GraphEventProviderInterface::class, $this->graphEventProvider);
    }

    public function test_user_member_of_team_and_sector_groups_receives_snapshot_on_bootstrap(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['team.member@example.test'] = [
            new EntraUserGroup('group-team-a', 'Equipe A'),
            new EntraUserGroup('group-support', 'Setor Suporte'),
        ];

        $event = $this->createCalendarGlobalEvent('team.member@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'group-team-a',
            'team_name' => 'Equipe A',
            'sector_code' => 'group-support',
            'sector_name' => 'Setor Suporte',
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
        ]);
    }

    public function test_new_team_and_new_sector_are_classified_without_code_or_env_change(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['new.member@example.test'] = [
            new EntraUserGroup('group-team-e', 'Equipe E'),
            new EntraUserGroup('group-implantacao', 'Setor Implantacao'),
        ];

        $event = $this->createCalendarGlobalEvent('new.member@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'group-team-e',
            'team_name' => 'Equipe E',
            'sector_code' => 'group-implantacao',
            'sector_name' => 'Setor Implantacao',
            'organization_resolution_status' => 'resolved',
        ]);
    }

    public function test_mail_enabled_security_group_is_inferred_as_sector_when_no_sector_rule_matches(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['mail.enabled.sector@example.test'] = [
            new EntraUserGroup('group-mail-list', 'Lista Operacional', 'lista.operacional@example.test', false),
            new EntraUserGroup('group-team-dynamic', 'Equipe Dinamica', null, true),
            new EntraUserGroup('group-role', 'Administrative Role Group', null, true),
            new EntraUserGroup('group-mail-enabled-security', 'grupo_operacional', 'grupo.operacional@example.test', true),
        ];

        $event = $this->createCalendarGlobalEvent('mail.enabled.sector@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'group-team-dynamic',
            'team_name' => 'Equipe Dinamica',
            'sector_code' => 'group-mail-enabled-security',
            'sector_name' => 'grupo_operacional',
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
        ]);

        $externalIdentifiers = json_decode(
            (string) DB::table('calendar_accounts')->where('id', $event['calendar_account_id'])->value('external_identifiers'),
            true,
        );

        $this->assertSame(
            'mail_enabled_security_group',
            $externalIdentifiers['entra_group_last_sync']['sector_resolution_strategy'] ?? null,
        );
    }

    public function test_multiple_team_memberships_mark_account_as_pending_conflict(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['conflict.team@example.test'] = [
            new EntraUserGroup('group-team-a', 'Equipe A'),
            new EntraUserGroup('group-team-b', 'Equipe B'),
        ];

        $event = $this->createCalendarGlobalEvent('conflict.team@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => null,
            'sector_code' => null,
            'organization_resolution_status' => 'pending',
            'organization_resolution_source' => 'unresolved',
        ]);
        $this->assertNotNull(DB::table('calendar_accounts')->where('id', $event['calendar_account_id'])->value('external_identifiers'));

        $externalIdentifiers = json_decode(
            (string) DB::table('calendar_accounts')->where('id', $event['calendar_account_id'])->value('external_identifiers'),
            true,
        );
        $this->assertSame('Equipe A', $externalIdentifiers['entra_group_conflict']['team_groups'][0]['name'] ?? null);
        $this->assertSame('Equipe B', $externalIdentifiers['entra_group_conflict']['team_groups'][1]['name'] ?? null);
    }

    public function test_multiple_sector_memberships_mark_account_as_pending_conflict(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['conflict.sector@example.test'] = [
            new EntraUserGroup('group-sector-a', 'Setor Suporte'),
            new EntraUserGroup('group-sector-b', 'Setor Implantacao'),
        ];

        $event = $this->createCalendarGlobalEvent('conflict.sector@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => null,
            'sector_code' => null,
            'organization_resolution_status' => 'pending',
            'organization_resolution_source' => 'unresolved',
        ]);
    }

    public function test_multiple_inferred_sector_candidates_mark_account_as_pending_conflict(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['conflict.inferred.sector@example.test'] = [
            new EntraUserGroup('group-team-a', 'Equipe A'),
            new EntraUserGroup('group-mail-enabled-a', 'grupo_operacional_a', 'grupo.operacional.a@example.test', true),
            new EntraUserGroup('group-mail-enabled-b', 'grupo_operacional_b', 'grupo.operacional.b@example.test', true),
        ];

        $event = $this->createCalendarGlobalEvent('conflict.inferred.sector@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => null,
            'sector_code' => null,
            'organization_resolution_status' => 'pending',
            'organization_resolution_source' => 'unresolved',
        ]);

        $externalIdentifiers = json_decode(
            (string) DB::table('calendar_accounts')->where('id', $event['calendar_account_id'])->value('external_identifiers'),
            true,
        );

        $this->assertSame(
            ['group-mail-enabled-a', 'group-mail-enabled-b'],
            $externalIdentifiers['entra_group_conflict']['sector_group_ids'] ?? [],
        );
        $this->assertSame(
            'mail_enabled_security_group',
            $externalIdentifiers['entra_group_last_sync']['sector_resolution_strategy'] ?? null,
        );
    }

    public function test_user_without_classified_groups_stays_unresolved_pending(): void
    {
        Queue::fake();
        $this->groupProvider->groupsByUser['unresolved.member@example.test'] = [
            new EntraUserGroup('group-random', 'Comite Interno'),
        ];

        $event = $this->createCalendarGlobalEvent('unresolved.member@example.test');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => null,
            'sector_code' => null,
            'organization_resolution_status' => 'pending',
            'organization_resolution_source' => 'unresolved',
        ]);
    }

    public function test_graph_failure_does_not_clear_existing_snapshot(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('survivor.member@example.test', [
            'team_code' => 'existing-team',
            'team_name' => 'Equipe Existente',
            'sector_code' => 'existing-sector',
            'sector_name' => 'Setor Existente',
        ]);
        $account = app(\App\Application\Contracts\CalendarAccountRepositoryInterface::class)
            ->findById($event['calendar_account_id']);

        $this->groupProvider->failedUsers = ['survivor.member@example.test'];

        app(EntraOrganizationResolverService::class)->refreshCalendarAccount(
            account: $account,
            sourceSystem: 'calendar_global',
            operationType: 'test_organization_refresh',
        );

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'existing-team',
            'team_name' => 'Equipe Existente',
            'sector_code' => 'existing-sector',
            'sector_name' => 'Setor Existente',
            'organization_resolution_status' => 'resolved',
        ]);
    }

    public function test_incremental_sync_refreshes_organization_snapshot_for_account(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('incremental.member@example.test');
        $this->groupProvider->groupsByUser['incremental.member@example.test'] = [
            new EntraUserGroup('group-team-a', 'Equipe A'),
        ];
        $this->groupProvider->requestedUsers = [];
        $syncJobId = $this->createSyncJob($event['calendar_account_id'], SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value);

        app(CalendarAccountGraphSyncExecutionService::class)->executeIncremental(
            calendarAccountId: $event['calendar_account_id'],
            syncJobId: $syncJobId,
            sourceSystem: 'calendar_global',
        );

        $this->assertSame(['incremental.member@example.test'], $this->groupProvider->requestedUsers);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'group-team-a',
            'team_name' => 'Equipe A',
        ]);
    }

    public function test_full_sync_refreshes_organization_snapshot_for_account(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('full.member@example.test');
        $this->groupProvider->groupsByUser['full.member@example.test'] = [
            new EntraUserGroup('group-team-full', 'Equipe Full'),
        ];
        $this->groupProvider->requestedUsers = [];
        $syncJobId = $this->createSyncJob($event['calendar_account_id'], SyncJobType::SYNC_FULL_ACCOUNT->value);

        app(CalendarAccountGraphSyncExecutionService::class)->executeFull(
            calendarAccountId: $event['calendar_account_id'],
            syncJobId: $syncJobId,
            sourceSystem: 'calendar_global',
        );

        $this->assertSame(['full.member@example.test'], $this->groupProvider->requestedUsers);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'group-team-full',
            'team_name' => 'Equipe Full',
        ]);
    }

    public function test_range_sync_refreshes_organization_snapshot_for_account(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('range.member@example.test');
        $this->groupProvider->groupsByUser['range.member@example.test'] = [
            new EntraUserGroup('group-support', 'Setor Suporte'),
        ];
        $this->groupProvider->requestedUsers = [];
        $syncJobId = $this->createSyncJob($event['calendar_account_id'], SyncJobType::SYNC_RANGE_ACCOUNT->value, [
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-02T00:00:00-03:00',
        ]);

        app(CalendarAccountGraphSyncExecutionService::class)->executeRange(
            calendarAccountId: $event['calendar_account_id'],
            syncJobId: $syncJobId,
            sourceSystem: 'calendar_global',
            startsAt: '2026-04-01T00:00:00-03:00',
            endsAt: '2026-04-02T00:00:00-03:00',
        );

        $this->assertSame(['range.member@example.test'], $this->groupProvider->requestedUsers);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'sector_code' => 'group-support',
            'sector_name' => 'Setor Suporte',
        ]);
    }

    public function test_manual_command_service_uses_dynamic_user_group_resolution(): void
    {
        Queue::fake();
        config()->set('services.entra_organization.auto_resolution_enabled', false);
        $event = $this->createCalendarGlobalEvent('manual.member@example.test');
        config()->set('services.entra_organization.auto_resolution_enabled', true);
        $this->groupProvider->groupsByUser['manual.member@example.test'] = [
            new EntraUserGroup('group-team-e', 'Equipe E'),
        ];

        $result = app(EntraOrganizationGroupSyncService::class)->sync();

        $this->assertSame(1, $result->accountsScanned);
        $this->assertSame(1, $result->accountsUpdated);
        $this->assertSame(1, $result->groupsRead);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $event['calendar_account_id'],
            'team_code' => 'group-team-e',
            'team_name' => 'Equipe E',
        ]);
    }

    public function test_events_get_with_unknown_owner_email_returns_not_found_without_bootstrap_or_graph(): void
    {
        Queue::fake();
        $this->groupProvider->requestedUsers = [];

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?owner_email=inexistente@secullum.com.br');

        $response
            ->assertNotFound()
            ->assertJsonPath('error_code', 'CALENDAR_ACCOUNT_NOT_FOUND')
            ->assertJsonPath('details.filter', 'owner_email')
            ->assertJsonPath('details.value', 'inexistente@secullum.com.br');
        $this->assertDatabaseCount('calendar_accounts', 0);
        $this->assertSame([], $this->groupProvider->requestedUsers);
    }

    public function test_calendar_view_get_with_unknown_owner_email_returns_not_found_without_bootstrap_or_graph(): void
    {
        Queue::fake();
        $this->groupProvider->requestedUsers = [];

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&owner_email=inexistente@secullum.com.br');

        $response
            ->assertNotFound()
            ->assertJsonPath('error_code', 'CALENDAR_ACCOUNT_NOT_FOUND')
            ->assertJsonPath('details.filter', 'owner_email');
        $this->assertDatabaseCount('calendar_accounts', 0);
        $this->assertSame([], $this->groupProvider->requestedUsers);
    }

    public function test_get_search_routes_return_not_found_for_unknown_organization_filters(): void
    {
        Queue::fake();
        $this->groupProvider->requestedUsers = [];

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?team_code=unknown-team')
            ->assertNotFound()
            ->assertJsonPath('error_code', 'TEAM_NOT_FOUND')
            ->assertJsonPath('details.filter', 'team_code')
            ->assertJsonPath('details.value', 'unknown-team');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&sector_code=unknown-sector')
            ->assertNotFound()
            ->assertJsonPath('error_code', 'SECTOR_NOT_FOUND')
            ->assertJsonPath('details.filter', 'sector_code')
            ->assertJsonPath('details.value', 'unknown-sector');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/sync-status?owner_email=inexistente@secullum.com.br')
            ->assertNotFound()
            ->assertJsonPath('error_code', 'CALENDAR_ACCOUNT_NOT_FOUND')
            ->assertJsonPath('details.filter', 'owner_email');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?calendar_account_id=00000000-0000-4000-8000-000000000099')
            ->assertNotFound()
            ->assertJsonPath('error_code', 'CALENDAR_ACCOUNT_NOT_FOUND')
            ->assertJsonPath('details.filter', 'calendar_account_id');

        $this->assertDatabaseCount('calendar_accounts', 0);
        $this->assertSame([], $this->groupProvider->requestedUsers);
    }

    public function test_get_routes_with_existing_owner_email_filter_locally_without_graph(): void
    {
        Queue::fake();
        $expected = $this->createCalendarGlobalEvent('existing.owner@example.test', [
            'team_code' => 'group-team-a',
            'team_name' => 'Equipe A',
        ]);
        $this->createCalendarGlobalEvent('other.owner@example.test', [
            'team_code' => 'group-team-b',
            'team_name' => 'Equipe B',
        ]);
        $this->groupProvider->requestedUsers = [];

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?owner_email=existing.owner@example.test')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $expected['id'])
            ->assertJsonCount(1, 'data.items');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&owner_email=existing.owner@example.test')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $expected['id'])
            ->assertJsonCount(1, 'data.items');

        $this->assertSame([], $this->groupProvider->requestedUsers);
    }

    public function test_calendar_view_reads_local_snapshot_without_calling_graph(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('view.member@example.test', [
            'team_code' => 'group-team-a',
            'team_name' => 'Equipe A',
            'sector_code' => 'group-support',
            'sector_name' => 'Setor Suporte',
        ]);
        $this->groupProvider->requestedUsers = [];

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&team_code=group-team-a');

        $response
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.team_code', 'group-team-a');
        $this->assertSame([], $this->groupProvider->requestedUsers);
    }

    /**
     * @param  array<string, string>|null  $organization
     * @return array{id: string, calendar_account_id: string}
     */
    private function createCalendarGlobalEvent(string $ownerEmail, ?array $organization = null): array
    {
        $this->createCalendarAccount($ownerEmail, $organization);

        $payload = [
            'owner_email' => $ownerEmail,
            'title' => 'Organization sync test',
            'description' => 'Organization sync test event',
            'starts_at' => '2026-04-08T10:00:00-03:00',
            'ends_at' => '2026-04-08T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'external_reference' => 'org-sync:'.$ownerEmail,
            'idempotency_key' => 'org-sync-'.(string) Str::uuid(),
        ];

        if ($organization !== null) {
            $payload['organization'] = $organization;
        }

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $payload);

        $response->assertCreated();

        if ($organization !== null) {
            $this->applyOrganizationSnapshot($ownerEmail, $organization);
        }

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    /**
     * @param  array<string, string>|null  $organization
     */
    private function createCalendarAccount(string $ownerEmail, ?array $organization = null): void
    {
        $ownerEmail = mb_strtolower($ownerEmail);

        if (DB::table('calendar_accounts')->where('owner_email', $ownerEmail)->exists()) {
            return;
        }

        if ($organization === null) {
            app(\App\Application\Services\CalendarAccountProvisioningService::class)->createByOwnerEmail(
                ownerEmail: $ownerEmail,
                sourceSystem: 'calendar_global',
                calendarAccessProfileCode: 'global_read_write',
                syncEnabled: true,
                panelAccessEnabled: false,
            );

            return;
        }

        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $this->normalizeOrganizationCode($organization['team_code'] ?? null),
            'team_name' => $organization['team_name'] ?? null,
            'sector_code' => $this->normalizeOrganizationCode($organization['sector_code'] ?? null),
            'sector_name' => $organization['sector_name'] ?? null,
            'leader_email' => $organization['leader_email'] ?? null,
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

    private function normalizeOrganizationCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * @param  array<string, string>  $organization
     */
    private function applyOrganizationSnapshot(string $ownerEmail, array $organization): void
    {
        DB::table('calendar_accounts')
            ->where('owner_email', mb_strtolower($ownerEmail))
            ->update([
                'team_code' => $this->normalizeOrganizationCode($organization['team_code'] ?? null),
                'team_name' => $organization['team_name'] ?? null,
                'sector_code' => $this->normalizeOrganizationCode($organization['sector_code'] ?? null),
                'sector_name' => $organization['sector_name'] ?? null,
                'leader_email' => $organization['leader_email'] ?? null,
                'organization_resolution_status' => 'resolved',
                'organization_resolution_source' => 'payload_override',
                'organization_resolved_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createSyncJob(string $calendarAccountId, string $jobType, array $payload = []): string
    {
        $id = (string) Str::uuid();
        DB::table('sync_jobs')->insert([
            'id' => $id,
            'job_type' => $jobType,
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'provider' => 'microsoft_graph',
            'payload' => json_encode(['calendar_account_id' => $calendarAccountId] + $payload),
            'calendar_account_id' => $calendarAccountId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}

class FakeEntraUserGroupProvider implements EntraUserGroupProviderInterface
{
    /**
     * @var array<string, array<int, EntraUserGroup>>
     */
    public array $groupsByUser = [];

    /**
     * @var array<int, string>
     */
    public array $failedUsers = [];

    /**
     * @var array<int, string>
     */
    public array $requestedUsers = [];

    public function groupsForUser(string $userId): array
    {
        $this->requestedUsers[] = $userId;

        if (in_array($userId, $this->failedUsers, true)) {
            throw new RuntimeException('Graph user group read failed for '.$userId);
        }

        return $this->groupsByUser[$userId] ?? [];
    }
}

class FakeGraphEventProviderForOrganizationSync implements GraphEventProviderInterface
{
    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse
    {
        return new GraphEventResponse(providerEventId: 'created-event');
    }

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse
    {
        return new GraphEventResponse(providerEventId: $request->providerEventId);
    }

    public function deleteEvent(GraphDeleteEventRequest $request): void
    {
    }

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse
    {
        return new GraphEventResponse(providerEventId: $request->providerEventId);
    }

    public function listEventsByRange(GraphListEventsRequest $request): array
    {
        return [];
    }

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse
    {
        return new GraphDeltaEventsResponse(items: [], nextToken: null, deltaToken: 'delta-token');
    }
}
