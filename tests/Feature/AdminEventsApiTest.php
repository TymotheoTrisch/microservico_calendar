<?php

namespace Tests\Feature;

use App\Application\Contracts\EntraGroupMemberProviderInterface;
use App\Application\Contracts\EntraUserGroupProviderInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminEventsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('admin.auth.enabled', true);
        config()->set('admin.auth.bootstrap_email', 'admin@local');
        config()->set('admin.auth.bootstrap_name', 'Calendar Admin');
        config()->set('admin.auth.bootstrap_password_hash', Hash::make('secret-admin-password'));
        config()->set('admin.auth.token_secret', 'admin-test-token-secret');
        config()->set('admin.auth.token_ttl_minutes', 60);
        config()->set('admin.auth.bootstrap_roles', ['platform_admin']);
    }

    public function test_admin_with_events_read_lists_events(): void
    {
        $event = $this->createEvent(ownerEmail: 'admin.list@example.test');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event)
            ->assertJsonPath('data.items.0.is_all_day', false)
            ->assertJsonStructure(['data' => ['items', 'pagination'], 'meta' => ['request_id']]);

        $this->assertStringNotContainsString('event'.'_type', json_encode($response->json(), JSON_THROW_ON_ERROR));
    }

    public function test_admin_without_events_read_receives_403(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['unknown_admin_role']);

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');
    }

    public function test_non_platform_admin_without_calendar_profile_sees_no_events(): void
    {
        config()->set('admin.auth.bootstrap_email', 'own.scope@example.test');
        config()->set('admin.auth.bootstrap_roles', ['operations_viewer']);

        $own = $this->createEvent(ownerEmail: 'own.scope@example.test');
        $other = $this->createEvent(ownerEmail: 'other.scope@example.test');

        $response = $this->withHeaders($this->adminHeaders(email: 'own.scope@example.test'))
            ->getJson('/api/admin/events')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertNotContains($own, $ids);
        $this->assertNotContains($other, $ids);
    }

    public function test_calendar_access_profile_on_calendar_account_scopes_events(): void
    {
        foreach ([
            'own_read_only' => ['profile-own-read@example.test', ['own-profile-read'], ['other-profile-read']],
            'own_read_write' => ['profile-own-write@example.test', ['own-profile-write'], ['other-profile-write']],
        ] as $profile => [$email, $visibleTitles, $hiddenTitles]) {
            $this->createEvent(ownerEmail: $email, title: $visibleTitles[0]);
            $this->createEvent(ownerEmail: 'other.'.$email, title: $hiddenTitles[0]);
            $headers = $this->calendarAccountHeaders($email, $profile);

            $titles = array_column(
                $this->withHeaders($headers)
                    ->getJson('/api/admin/events')
                    ->assertOk()
                    ->json('data.items'),
                'title',
            );

            $this->assertContains($visibleTitles[0], $titles);
            $this->assertNotContains($hiddenTitles[0], $titles);
        }
    }

    public function test_admin_event_visibility_uses_calendar_access_profile_scope(): void
    {
        $own = $this->createEvent(ownerEmail: 'team.scope@example.test', title: 'own-visible', teamCode: 'team-scope', sectorCode: 'sector-scope');
        $team = $this->createEvent(ownerEmail: 'team.peer@example.test', title: 'team-visible', teamCode: 'team-scope', sectorCode: 'sector-other');
        $sector = $this->createEvent(ownerEmail: 'sector.peer@example.test', title: 'sector-visible', teamCode: 'team-other', sectorCode: 'sector-scope');
        $outside = $this->createEvent(ownerEmail: 'outside@example.test', title: 'outside-hidden', teamCode: 'team-other', sectorCode: 'sector-other');
        $headers = $this->calendarAccountHeaders('team.scope@example.test', 'own_write_team_sector_read');

        $ids = array_column(
            $this->withHeaders($headers)
                ->getJson('/api/admin/events')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($own, $ids);
        $this->assertContains($team, $ids);
        $this->assertContains($sector, $ids);
        $this->assertNotContains($outside, $ids);

        $noScopeOwn = $this->createEvent(ownerEmail: 'no-scope@example.test', title: 'no-scope-own', teamCode: null, sectorCode: null);
        $noScopeOther = $this->createEvent(ownerEmail: 'no-scope-other@example.test', title: 'no-scope-other', teamCode: 'team-scope', sectorCode: 'sector-scope');
        $noScopeHeaders = $this->calendarAccountHeaders('no-scope@example.test', 'own_write_team_sector_write');

        $noScopeIds = array_column(
            $this->withHeaders($noScopeHeaders)
                ->getJson('/api/admin/events')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($noScopeOwn, $noScopeIds);
        $this->assertNotContains($noScopeOther, $noScopeIds);
    }

    public function test_platform_admin_sees_all_events(): void
    {
        $first = $this->createEvent(ownerEmail: 'platform.first@example.test');
        $second = $this->createEvent(ownerEmail: 'platform.second@example.test');

        $ids = array_column(
            $this->withHeaders($this->adminHeaders())
                ->getJson('/api/admin/events')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($first, $ids);
        $this->assertContains($second, $ids);
    }

    public function test_list_filters_by_owner_email(): void
    {
        $allowed = $this->createEvent(ownerEmail: 'owner.allowed@example.test');
        $blocked = $this->createEvent(ownerEmail: 'owner.blocked@example.test');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?owner_email=owner.allowed@example.test')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($allowed, $ids);
        $this->assertNotContains($blocked, $ids);
    }

    public function test_list_filters_by_publication_state(): void
    {
        $linked = $this->createEvent(ownerEmail: 'linked@example.test');
        $orphan = $this->createEvent(ownerEmail: 'orphan@example.test');
        $this->linkEvent($linked);

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?publication_state=linked')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($linked, $ids);
        $this->assertNotContains($orphan, $ids);
    }

    public function test_list_filters_by_pending_publication_state(): void
    {
        $pending = $this->createEvent(ownerEmail: 'pending.publication@example.test');
        $clean = $this->createEvent(ownerEmail: 'clean.publication@example.test');
        $this->createSyncJob($pending, status: 'pending');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?publication_state=pending')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($pending, $ids);
        $this->assertNotContains($clean, $ids);
    }

    public function test_list_filters_by_operation_state(): void
    {
        $failed = $this->createEvent(ownerEmail: 'failed.operation@example.test');
        $clean = $this->createEvent(ownerEmail: 'clean.operation@example.test');
        $this->createSyncJob($failed, status: 'failed', errorCode: 'GRAPH_SECRET_ERROR', errorMessage: 'client_secret=abc failed');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?operation_state=failed')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($failed, $ids);
        $this->assertNotContains($clean, $ids);
    }

    public function test_list_filters_by_pending_operation_state(): void
    {
        $pending = $this->createEvent(ownerEmail: 'pending.operation@example.test');
        $clean = $this->createEvent(ownerEmail: 'clean.operation@example.test');
        $this->createSyncJob($pending, status: 'pending');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?operation_state=pending')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($pending, $ids);
        $this->assertNotContains($clean, $ids);
    }

    public function test_list_filters_by_team_and_sector_codes(): void
    {
        $allowed = $this->createEvent(ownerEmail: 'team.sector.allowed@example.test', teamCode: 'team-a', sectorCode: 'sector-a');
        $blocked = $this->createEvent(ownerEmail: 'team.sector.blocked@example.test', teamCode: 'team-b', sectorCode: 'sector-b');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?team_code=TEAM-A&sector_code=SECTOR-A')
            ->assertOk();

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($allowed, $ids);
        $this->assertNotContains($blocked, $ids);
    }

    public function test_include_deleted_false_hides_soft_deleted_and_true_returns_it(): void
    {
        $deleted = $this->createEvent(ownerEmail: 'deleted@example.test', deleted: true);

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?include_deleted=false')
            ->assertOk()
            ->assertJsonMissing(['id' => $deleted]);

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?include_deleted=true')
            ->assertOk()
            ->assertJsonFragment(['id' => $deleted]);
    }

    public function test_detail_returns_soft_deleted_event_with_publication_and_diagnostics(): void
    {
        $event = $this->createEvent(ownerEmail: 'detail.deleted@example.test', deleted: true);
        $this->linkEvent($event);

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events/'.$event)
            ->assertOk()
            ->assertJsonPath('data.event.id', $event)
            ->assertJsonPath('data.event.description_format', 'text')
            ->assertJsonPath('data.event.importance', 'normal')
            ->assertJsonPath('data.event.show_as', 'busy')
            ->assertJsonPath('data.event.response_requested', true)
            ->assertJsonPath('data.publication.status', 'linked')
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.summary.has_active_graph_link', true);

        $this->assertStringNotContainsString('event'.'_type', json_encode($response->json(), JSON_THROW_ON_ERROR));
    }

    public function test_detail_treats_integration_error_before_completed_job_as_residual_failure(): void
    {
        $event = $this->createEvent(ownerEmail: 'detail.residual@example.test');
        $this->linkEvent($event);
        $this->createIntegrationError($event, now()->subHour());
        $this->createSyncJob($event, status: 'completed');

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events/'.$event)
            ->assertOk()
            ->assertJsonPath('data.summary.has_failed_operation', false)
            ->assertJsonPath('data.summary.has_residual_failure', true)
            ->assertJsonPath('data.summary.failure_source', 'integration_error')
            ->assertJsonPath('data.summary.failure_state', 'residual')
            ->assertJsonPath('data.summary.failure_code', 'GRAPH_PERMANENT_ERROR')
            ->assertJsonPath('data.summary.recommended_action', 'none');
    }

    public function test_detail_does_not_treat_account_integration_error_as_event_failure(): void
    {
        $event = $this->createEvent(ownerEmail: 'detail.account-error@example.test');
        $this->linkEvent($event);
        $accountId = DB::table('calendar_events')->where('id', $event)->value('calendar_account_id');

        $this->createAccountIntegrationError((string) $accountId, now()->subMonth());
        $this->createSyncJob($event, status: 'completed');

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events/'.$event)
            ->assertOk()
            ->assertJsonPath('data.latest_integration_error', null)
            ->assertJsonPath('data.summary.has_failed_operation', false)
            ->assertJsonPath('data.summary.has_residual_failure', false)
            ->assertJsonPath('data.summary.failure_source', null)
            ->assertJsonPath('data.summary.recommended_action', 'none');
    }

    public function test_admin_telemetry_requires_events_inspect(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['auditor']);
        $event = $this->createEvent(ownerEmail: 'telemetry.denied@example.test');

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events/'.$event.'/telemetry')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');
    }

    public function test_admin_telemetry_does_not_call_graph_or_entra_and_sanitizes_payload(): void
    {
        $event = $this->createEvent(ownerEmail: 'telemetry.allowed@example.test');
        $this->createSyncJob($event, status: 'failed', errorCode: 'GRAPH_FAILED', errorMessage: 'Bearer token-value failed');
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

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events/'.$event.'/telemetry?include_payload=true')
            ->assertOk()
            ->assertJsonPath('data.sync_jobs.0.payload.authorization', '[REDACTED]');

        $this->assertStringContainsString('[REDACTED]', $response->json('data.sync_jobs.0.error_message'));
    }

    public function test_pagination_and_sorting_work(): void
    {
        $first = $this->createEvent(ownerEmail: 'sort.first@example.test', title: 'A event', startsAt: '2026-04-08T10:00:00+00:00');
        $second = $this->createEvent(ownerEmail: 'sort.second@example.test', title: 'B event', startsAt: '2026-04-09T10:00:00+00:00');

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?sort=title&direction=asc&page=1&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.last_page', 2);

        $this->assertSame($first, $response->json('data.items.0.id'));
        $this->assertNotSame($second, $response->json('data.items.0.id'));
    }

    public function test_events_list_accepts_all_visible_column_sort_keys(): void
    {
        $first = $this->createEvent(
            ownerEmail: 'sort.columns.a@example.test',
            title: 'A visible sort',
            sourceSystem: 'calendar_global',
            status: 'active',
            teamCode: 'team-a',
            sectorCode: 'sector-a',
        );
        $second = $this->createEvent(
            ownerEmail: 'sort.columns.b@example.test',
            title: 'B visible sort',
            sourceSystem: 'home_office',
            status: 'cancelled',
            teamCode: 'team-b',
            sectorCode: 'sector-b',
        );
        $this->linkEvent($first);
        $this->createSyncJob($second, status: 'pending');

        foreach (['title', 'owner_email', 'starts_at', 'source_system', 'status', 'publication_state', 'team_name'] as $sort) {
            $this->withHeaders($this->adminHeaders())
                ->getJson('/api/admin/events?sort='.$sort.'&direction=asc&page=1&per_page=1')
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 2);
        }
    }

    public function test_events_list_sorts_organization_with_missing_teams_at_direction_boundary(): void
    {
        $teamA = $this->createEvent(ownerEmail: 'sort.team.a@example.test', teamCode: 'a-team', sectorCode: 'sector-a');
        $teamC = $this->createEvent(ownerEmail: 'sort.team.c@example.test', teamCode: 'c-team', sectorCode: 'sector-c');
        $withoutTeam = $this->createEvent(ownerEmail: 'sort.team.empty@example.test', teamCode: null, sectorCode: null);

        $ascending = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?sort=team_name&direction=asc&page=1&per_page=1')
            ->assertOk();

        $descending = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events?sort=team_name&direction=desc&page=1&per_page=1')
            ->assertOk();

        $this->assertSame($teamA, $ascending->json('data.items.0.id'));
        $this->assertNotSame($teamC, $ascending->json('data.items.0.id'));
        $this->assertSame($withoutTeam, $descending->json('data.items.0.id'));
    }

    public function test_events_list_uses_bounded_query_count_for_paginated_result(): void
    {
        $headers = $this->adminHeaders();

        for ($index = 0; $index < 40; $index++) {
            $this->createEvent(
                ownerEmail: sprintf('budget.%02d@example.test', $index),
                title: sprintf('Budget event %02d', $index),
                startsAt: sprintf('2026-04-%02dT10:00:00+00:00', ($index % 20) + 1),
            );
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeaders($headers)
            ->getJson('/api/admin/events?page=1&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 40);

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(18, $queryCount, 'Admin events list query count should stay bounded by page size.');
    }

    /**
     * @return array<string, string>
     */
    private function adminHeaders(string $email = 'admin@local', string $password = 'secret-admin-password'): array
    {
        $token = (string) $this->postJson('/api/admin/auth/login', [
            'email' => $email,
            'password' => $password,
        ])->json('data.token');

        $this->withAdminSession($token);

        return [
            'Accept' => 'application/json',
        ];
    }

    private function createEvent(
        string $ownerEmail,
        string $title = 'Admin event',
        string $sourceSystem = 'calendar_global',
        string $status = 'active',
        ?string $teamCode = 'team-admin',
        ?string $sectorCode = 'sector-admin',
        string $startsAt = '2026-04-08T10:00:00+00:00',
        bool $deleted = false,
    ): string {
        $accountId = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $now = now();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'provider_calendar_id' => null,
            'owner_email' => mb_strtolower($ownerEmail),
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Team '.$teamCode : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Sector '.$sectorCode : null,
            'leader_email' => null,
            'external_identifiers' => null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_dynamic',
            'organization_resolved_at' => $now,
            'sync_enabled' => true,
            'last_synced_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => mb_strtolower($ownerEmail),
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Team '.$teamCode : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Sector '.$sectorCode : null,
            'leader_email' => null,
            'organization_resolution_status' => 'resolved',
            'authority' => $sourceSystem === 'calendar_global' ? 'internal_optional_publication' : 'external_source',
            'source_system' => $sourceSystem,
            'title' => $title,
            'description' => 'Description',
            'description_format' => 'text',
            'starts_at' => $startsAt,
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => $status,
            'idempotency_key' => 'admin-'.(string) Str::uuid(),
            'external_reference' => 'external-'.(string) Str::uuid(),
            'metadata' => json_encode(['authorization' => 'Bearer raw-token'], JSON_THROW_ON_ERROR),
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
            'deleted_at' => $deleted ? $now : null,
        ]);

        return $eventId;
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

    private function createSyncJob(string $eventId, string $status, ?string $errorCode = null, ?string $errorMessage = null): string
    {
        $jobId = (string) Str::uuid();

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => 'graph_event_update',
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'started_at' => now(),
            'finished_at' => now(),
            'processed_count' => 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'payload' => json_encode([
                'event_id' => $eventId,
                'authorization' => 'Bearer raw-token',
                'client_secret' => 'super-secret',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $jobId;
    }

    private function createIntegrationError(string $eventId, mixed $occurredAt = null): void
    {
        $occurredAt ??= now();

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_event_update',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => 'Graph failed Authorization: Bearer secret-token',
            'payload' => json_encode(['event_id' => $eventId, 'token' => 'secret-token'], JSON_THROW_ON_ERROR),
            'retryable' => false,
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);
    }

    private function createAccountIntegrationError(string $accountId, mixed $occurredAt = null): void
    {
        $occurredAt ??= now();

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'sync_incremental_account',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => 'Account sync failed Authorization: Bearer secret-token',
            'payload' => json_encode(['calendar_account_id' => $accountId, 'token' => 'secret-token'], JSON_THROW_ON_ERROR),
            'retryable' => false,
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function calendarAccountHeaders(string $email, string $profile): array
    {
        $accountId = DB::table('calendar_accounts')->where('owner_email', mb_strtolower($email))->value('id');
        $profileId = DB::table('admin_calendar_access_profiles')->where('code', $profile)->value('id');

        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => $profileId,
            'updated_at' => now(),
        ]);

        $this->app->instance(AdminEntraJwtValidator::class, new class extends AdminEntraJwtValidator {
            public function __construct()
            {
            }

            public function validate(string $jwt): AdminEntraJwtClaims
            {
                return new AdminEntraJwtClaims(
                    'oid-'.str_replace(['@', '.'], '-', $jwt),
                    'tenant-id',
                    $jwt,
                    $jwt,
                    ['aud' => 'api://admin-api'],
                );
            }
        });
        $this->app->forgetInstance(AdminAuthTokenService::class);

        $token = (string) $this->postJson('/api/admin/auth/entra-login', [
            'access_token' => $email,
        ])->json('data.token');

        $this->withAdminSession($token);

        return [
            'Accept' => 'application/json',
        ];
    }
}
