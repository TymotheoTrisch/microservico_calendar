<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrganizationSnapshotFilterTest extends TestCase
{
    use RefreshDatabase;

    private const TEAM_A_ID = '2a5177bd-5739-4702-8e48-7a6d2455c08b';
    private const TEAM_B_ID = 'b059177b-f0fc-4afc-b577-5c2d1223ba29';
    private const SUPPORT_SECTOR_ID = '6a3d0e3e-1122-4d53-bfc2-35dd5bc39afa';

    public function test_events_list_filters_by_team_code_from_local_snapshot(): void
    {
        $teamA = $this->createCalendarGlobalEvent('team-a-owner@example.test', [
            'team_code' => strtoupper(self::TEAM_A_ID),
            'team_name' => 'Equipe A',
            'sector_code' => strtoupper(self::SUPPORT_SECTOR_ID),
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('team-b-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('no-org-owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?team_code='.strtoupper(self::TEAM_A_ID));

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $teamA['id'])
            ->assertJsonPath('data.items.0.team_code', self::TEAM_A_ID);
    }

    public function test_events_list_filters_by_sector_code_from_local_snapshot(): void
    {
        $teamA = $this->createCalendarGlobalEvent('support-a-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $teamB = $this->createCalendarGlobalEvent('support-b-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('no-sector-owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?sector_code='.self::SUPPORT_SECTOR_ID);

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $teamA['id'])
            ->assertJsonPath('data.items.1.id', $teamB['id']);
    }

    public function test_calendar_view_filters_by_team_code_and_sector_code_from_local_read_model(): void
    {
        $teamA = $this->createCalendarGlobalEvent('view-team-a-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('view-team-b-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('view-no-org-owner@example.test');

        $teamResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&team_code='.strtoupper(self::TEAM_A_ID));

        $teamResponse
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $teamA['id']);

        $sectorResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&sector_code='.self::SUPPORT_SECTOR_ID);

        $sectorResponse
            ->assertOk()
            ->assertJsonCount(2, 'data.items');
    }

    public function test_combined_team_and_sector_filter_uses_and_and_excludes_events_without_snapshot(): void
    {
        $matching = $this->createCalendarGlobalEvent('and-match-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('and-other-team-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('and-no-org-owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&team_code='.self::TEAM_A_ID.'&sector_code='.self::SUPPORT_SECTOR_ID);

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $matching['id']);
    }

    public function test_events_list_combined_team_and_sector_filter_uses_and(): void
    {
        $matching = $this->createCalendarGlobalEvent('events-and-match-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('events-and-other-team-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('events-and-no-org-owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?team_code='.self::TEAM_A_ID.'&sector_code='.self::SUPPORT_SECTOR_ID);

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $matching['id']);
    }

    public function test_read_filters_do_not_call_graph(): void
    {
        Http::fake();
        $this->createCalendarGlobalEvent('no-graph-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?team_code='.self::TEAM_A_ID)
            ->assertOk();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&sector_code='.self::SUPPORT_SECTOR_ID)
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_sync_status_can_filter_account_statuses_by_team_and_sector_snapshot(): void
    {
        $event = $this->createCalendarGlobalEvent('sync-status-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('sync-status-other-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/sync-status?team_code='.self::TEAM_A_ID.'&sector_code='.self::SUPPORT_SECTOR_ID);

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.account_statuses')
            ->assertJsonPath('data.account_statuses.0.calendar_account_id', $event['calendar_account_id']);
    }

    public function test_sync_status_filters_account_statuses_by_team_code(): void
    {
        $event = $this->createCalendarGlobalEvent('sync-status-team-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('sync-status-team-other-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('sync-status-team-no-org-owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/sync-status?team_code='.strtoupper(self::TEAM_A_ID));

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.account_statuses')
            ->assertJsonPath('data.account_statuses.0.calendar_account_id', $event['calendar_account_id']);
    }

    public function test_sync_status_filters_account_statuses_by_sector_code(): void
    {
        $teamA = $this->createCalendarGlobalEvent('sync-status-sector-a-owner@example.test', [
            'team_code' => self::TEAM_A_ID,
            'team_name' => 'Equipe A',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $teamB = $this->createCalendarGlobalEvent('sync-status-sector-b-owner@example.test', [
            'team_code' => self::TEAM_B_ID,
            'team_name' => 'Equipe B',
            'sector_code' => self::SUPPORT_SECTOR_ID,
            'sector_name' => 'Setor Suporte',
        ]);
        $this->createCalendarGlobalEvent('sync-status-sector-no-org-owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/sync-status?sector_code='.self::SUPPORT_SECTOR_ID);

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data.account_statuses')
            ->assertJsonPath('data.account_statuses.0.calendar_account_id', $teamA['calendar_account_id'])
            ->assertJsonPath('data.account_statuses.1.calendar_account_id', $teamB['calendar_account_id']);
    }

    /**
     * @param  array<string, string>|null  $organization
     * @return array{id: string, calendar_account_id: string}
     */
    private function createCalendarGlobalEvent(string $ownerEmail, ?array $organization = null): array
    {
        Queue::fake();
        $this->createCalendarAccount($ownerEmail, $organization);

        $payload = [
            'owner_email' => $ownerEmail,
            'event_type' => 'personal_event',
            'title' => 'Organization filter test',
            'starts_at' => '2026-04-08T10:00:00-03:00',
            'ends_at' => '2026-04-08T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'external_reference' => 'organization-filter:'.$ownerEmail,
            'idempotency_key' => 'organization-filter-'.(string) Str::uuid(),
        ];

        if ($organization !== null) {
            $payload['organization'] = $organization + [
                'leader_email' => 'leader@example.test',
            ];
        }

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $payload);

        $response->assertCreated();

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

        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $this->normalizeOrganizationCode($organization['team_code'] ?? null),
            'team_name' => $organization['team_name'] ?? null,
            'sector_code' => $this->normalizeOrganizationCode($organization['sector_code'] ?? null),
            'sector_name' => $organization['sector_name'] ?? null,
            'leader_email' => $organization['leader_email'] ?? 'leader@example.test',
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
}
