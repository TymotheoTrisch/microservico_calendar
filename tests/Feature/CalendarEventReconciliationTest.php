<?php

namespace Tests\Feature;

use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CalendarEventReconciliationTest extends TestCase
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
        config()->set('services.sync.stale_job_seconds', 300);
    }

    public function test_detects_missing_graph_link(): void
    {
        $eventId = $this->seedEvent();

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'missing_graph_link']);
    }

    public function test_detects_completed_job_without_graph_link(): void
    {
        $eventId = $this->seedEvent();
        $this->seedJob($eventId, 'completed');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'completed_job_without_graph_link']);
    }

    public function test_detects_failed_operation(): void
    {
        $eventId = $this->seedEvent();
        $this->seedJob($eventId, 'failed');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'failed_operation'])
            ->assertJsonFragment(['recommended_action' => 'reprocess_failed_job']);
    }

    public function test_ignores_historical_failed_operation_after_later_successful_graph_job(): void
    {
        $eventId = $this->seedEvent();
        $this->linkEvent($eventId, 'updated');
        $this->seedJob($eventId, 'failed', createdAt: now()->subMinutes(5));
        $this->seedJob($eventId, 'completed', createdAt: now(), jobType: 'graph_event_update');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonMissing(['code' => 'failed_operation']);
    }

    public function test_ignores_failed_update_after_completed_delete_for_deleted_event(): void
    {
        $eventId = $this->seedEvent(deleted: true);
        $this->linkEvent($eventId, 'deleted');
        $this->seedJob($eventId, 'completed', createdAt: now()->subMinute(), jobType: 'graph_event_delete');
        $this->seedJob($eventId, 'failed', createdAt: now(), jobType: 'graph_event_update');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonMissing(['code' => 'failed_operation']);
    }

    public function test_keeps_failed_delete_as_active_failed_operation(): void
    {
        $eventId = $this->seedEvent(deleted: true);
        $this->linkEvent($eventId, 'linked');
        $this->seedJob($eventId, 'failed', createdAt: now(), jobType: 'graph_event_delete');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'failed_operation'])
            ->assertJsonFragment(['recommended_action' => 'reprocess_failed_job']);
    }

    public function test_expired_account_checkpoint_is_reported_separately_from_linked_event_publication(): void
    {
        $eventId = $this->seedEvent();
        $this->linkEvent($eventId, 'linked');
        DB::table('sync_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => 'failed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $this->accountId,
            'finished_at' => now(),
            'processed_count' => 0,
            'failed_count' => 1,
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => '410 Gone SyncStateNotFound',
            'payload' => json_encode(['calendar_account_id' => $this->accountId], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sync_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => 'superseded',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $this->accountId,
            'finished_at' => now()->addMinute(),
            'processed_count' => 0,
            'failed_count' => 1,
            'error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
            'error_message' => 'Older expired checkpoint job superseded',
            'payload' => json_encode(['calendar_account_id' => $this->accountId], JSON_THROW_ON_ERROR),
            'created_at' => now()->addMinute(),
            'updated_at' => now()->addMinute(),
        ]);

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'sync_checkpoint_expired'])
            ->assertJsonFragment(['recommended_action' => 'run_full_sync'])
            ->assertJsonMissing(['code' => 'last_sync_failed']);
    }

    public function test_detects_processing_stale(): void
    {
        $eventId = $this->seedEvent();
        $this->seedJob($eventId, 'processing', createdAt: now()->subMinutes(20), startedAt: now()->subMinutes(20));

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'processing_stale']);
    }

    public function test_detects_graph_payload_limited(): void
    {
        $eventId = $this->seedEvent(metadata: ['graph_payload_limited' => true]);

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'graph_payload_limited'])
            ->assertJsonFragment(['recommended_action' => 'rehydrate_event']);
    }

    public function test_detects_event_soft_deleted_but_link_active(): void
    {
        $eventId = $this->seedEvent(deleted: true);
        $this->linkEvent($eventId, 'linked');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk()
            ->assertJsonFragment(['code' => 'event_soft_deleted_but_link_active'])
            ->assertJsonFragment(['severity' => 'critical']);
    }

    public function test_does_not_create_dangerous_repair(): void
    {
        $eventId = $this->seedEvent();
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        $findingId = (string) DB::table('calendar_event_reconciliation_findings')
            ->where('finding_code', 'missing_graph_link')
            ->value('id');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/findings/'.$findingId.'/run-action')
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'blocked');
    }

    public function test_dry_run_does_not_alter_database_and_apply_persists_findings(): void
    {
        $eventId = $this->seedEvent();

        Artisan::call('calendar:reconcile-events', ['--dry-run' => true, '--event-id' => $eventId]);
        $this->assertDatabaseCount('calendar_event_reconciliation_findings', 0);

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        $this->assertDatabaseHas('calendar_event_reconciliation_findings', [
            'calendar_event_id' => $eventId,
            'finding_code' => 'missing_graph_link',
            'status' => 'open',
        ]);
    }

    public function test_existing_finding_is_updated_without_duplicate_and_resolves_when_clear(): void
    {
        $eventId = $this->seedEvent();

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);

        $this->assertSame(1, DB::table('calendar_event_reconciliation_findings')->where('finding_code', 'missing_graph_link')->count());

        $this->linkEvent($eventId, 'linked');
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);

        $this->assertDatabaseHas('calendar_event_reconciliation_findings', [
            'calendar_event_id' => $eventId,
            'finding_code' => 'missing_graph_link',
            'status' => 'resolved',
        ]);
    }

    public function test_resolved_finding_reappears_as_reopened(): void
    {
        $eventId = $this->seedEvent();

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        $this->linkEvent($eventId, 'linked');
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        DB::table('event_links')->where('calendar_event_id', $eventId)->delete();
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);

        $this->assertDatabaseHas('calendar_event_reconciliation_findings', [
            'calendar_event_id' => $eventId,
            'finding_code' => 'missing_graph_link',
            'status' => 'reopened',
        ]);
    }

    public function test_ignored_finding_is_not_reopened_automatically(): void
    {
        $eventId = $this->seedEvent();
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        $findingId = (string) DB::table('calendar_event_reconciliation_findings')->value('id');

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/findings/'.$findingId.'/ignore', ['reason' => 'accepted risk'])
            ->assertOk();

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);

        $this->assertDatabaseHas('calendar_event_reconciliation_findings', [
            'id' => $findingId,
            'status' => 'ignored',
        ]);
    }

    public function test_auto_repair_only_executes_safe_action(): void
    {
        Bus::fake();
        config()->set('services.reconciliation.auto_repair_enabled', true);
        config()->set('services.reconciliation.auto_repair_codes', ['failed_operation', 'graph_payload_limited']);
        $eventId = $this->seedEvent();
        $failedJobId = $this->seedJob($eventId, 'failed');

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--auto-repair' => true, '--event-id' => $eventId]);

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_event_update',
            'status' => 'pending',
            'calendar_account_id' => $this->accountId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'sync_reprocess_request',
            'entity_id' => DB::table('sync_jobs')->where('id', '!=', $failedJobId)->where('status', 'pending')->value('id'),
        ]);
    }

    public function test_auto_repair_requires_explicit_config_enablement(): void
    {
        Bus::fake();
        config()->set('services.reconciliation.auto_repair_enabled', false);
        $eventId = $this->seedEvent();
        $this->seedJob($eventId, 'failed');

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--auto-repair' => true, '--event-id' => $eventId]);

        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_event_update',
            'status' => 'pending',
            'calendar_account_id' => $this->accountId,
        ]);
    }

    public function test_summary_alert_and_acknowledge_endpoints(): void
    {
        $eventId = $this->seedEvent(deleted: true);
        $this->linkEvent($eventId, 'linked');
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);

        $headers = $this->adminHeaders();
        $summary = $this->withHeaders($headers)
            ->getJson('/api/admin/reconciliation/summary')
            ->assertOk()
            ->assertJsonPath('data.total_critical', 1)
            ->json('data');

        $this->assertArrayHasKey('recommended_focus', $summary);

        $alertId = $this->withHeaders($headers)
            ->getJson('/api/admin/reconciliation/alerts')
            ->assertOk()
            ->assertJsonFragment(['alert_code' => 'critical_findings_detected'])
            ->json('data.items.0.id');

        $this->withHeaders($headers)
            ->postJson('/api/admin/reconciliation/alerts/'.$alertId.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.status', 'acknowledged');
    }

    public function test_cli_json_contains_operational_summary_fields(): void
    {
        $eventId = $this->seedEvent();

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId, '--json' => true]);
        $decoded = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('scanned', $decoded);
        $this->assertArrayHasKey('created', $decoded);
        $this->assertArrayHasKey('resolved', $decoded);
        $this->assertArrayHasKey('auto_repair_attempted', $decoded);
        $this->assertArrayHasKey('duration_ms', $decoded);
    }

    public function test_admin_list_run_action_and_ignore_require_permissions(): void
    {
        $eventId = $this->seedEvent();
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        $findingId = (string) DB::table('calendar_event_reconciliation_findings')->value('id');

        config()->set('admin.auth.bootstrap_roles', ['developer_observer']);
        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/reconciliation/findings')
            ->assertForbidden();

        config()->set('admin.auth.bootstrap_roles', ['operations_viewer']);
        $headers = $this->adminHeaders();
        $this->withHeaders($headers)
            ->getJson('/api/admin/reconciliation/findings')
            ->assertOk();
        $this->withHeaders($headers)
            ->postJson('/api/admin/reconciliation/findings/'.$findingId.'/run-action')
            ->assertForbidden();
        $this->withHeaders($headers)
            ->postJson('/api/admin/reconciliation/findings/'.$findingId.'/ignore')
            ->assertForbidden();
    }

    public function test_reconciliation_findings_can_be_filtered_by_source_system(): void
    {
        $calendarGlobalEventId = $this->seedEvent(sourceSystem: 'calendar_global');
        $this->seedJob($calendarGlobalEventId, 'failed');

        $this->accountId = null;
        $homeOfficeEventId = $this->seedEvent(sourceSystem: 'home_office', ownerEmail: 'home-office-reconcile@example.test');
        $this->seedJob($homeOfficeEventId, 'failed');

        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $calendarGlobalEventId]);
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $homeOfficeEventId]);

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/reconciliation/findings?source_system=home_office')
            ->assertOk();

        $this->assertNotEmpty($response->json('data.items'));
        $this->assertSame(
            [$homeOfficeEventId],
            collect($response->json('data.items'))->pluck('calendar_event_id')->unique()->values()->all(),
        );
    }

    public function test_reconciliation_findings_can_be_searched_by_evidence_message(): void
    {
        $eventId = $this->seedEvent();
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/reconciliation/findings?search=Microsoft%20Graph')
            ->assertOk()
            ->assertJsonPath('data.items.0.calendar_event_id', $eventId)
            ->assertJsonPath('data.items.0.finding_code', 'missing_graph_link');
    }

    public function test_admin_finding_detail_returns_happy_path_with_latest_job(): void
    {
        $eventId = $this->seedEvent();
        $jobId = $this->seedJob($eventId, 'failed');
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $eventId]);
        $findingId = (string) DB::table('calendar_event_reconciliation_findings')
            ->where('finding_code', 'failed_operation')
            ->value('id');

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/reconciliation/findings/'.$findingId)
            ->assertOk()
            ->assertJsonPath('data.id', $findingId)
            ->assertJsonPath('data.event.id', $eventId)
            ->assertJsonPath('data.account.id', $this->accountId)
            ->assertJsonPath('data.latest_job.id', $jobId);
    }

    public function test_reconciliation_actions_respect_admin_calendar_access_scope(): void
    {
        Bus::fake();

        $ownEventId = $this->seedScopedEvent('reconcile.scoped@example.test', 'team-scope', 'sector-scope');
        $foreignEventId = $this->seedScopedEvent('reconcile.foreign@example.test', 'team-foreign', 'sector-foreign');
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $ownEventId]);
        Artisan::call('calendar:reconcile-events', ['--apply' => true, '--event-id' => $foreignEventId]);

        $ownFindingId = (string) DB::table('calendar_event_reconciliation_findings')
            ->where('calendar_event_id', $ownEventId)
            ->value('id');
        $foreignFindingId = (string) DB::table('calendar_event_reconciliation_findings')
            ->where('calendar_event_id', $foreignEventId)
            ->value('id');
        $this->seedOperationsAdminRole();
        $scopedHeaders = $this->calendarAccountHeaders('reconcile.scoped@example.test', 'own_read_write');

        $ids = array_column(
            $this->withHeaders($scopedHeaders)
                ->getJson('/api/admin/reconciliation/findings')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($ownFindingId, $ids);
        $this->assertNotContains($foreignFindingId, $ids);

        $this->withHeaders($scopedHeaders)
            ->getJson('/api/admin/reconciliation/findings/'.$foreignFindingId)
            ->assertNotFound();

        $this->withHeaders($scopedHeaders)
            ->postJson('/api/admin/reconciliation/events/'.$foreignEventId.'/analyze')
            ->assertNotFound();

        $this->withHeaders($scopedHeaders)
            ->postJson('/api/admin/reconciliation/findings/'.$foreignFindingId.'/run-action')
            ->assertNotFound();

        $this->withHeaders($scopedHeaders)
            ->postJson('/api/admin/reconciliation/findings/'.$foreignFindingId.'/ignore')
            ->assertNotFound();
    }

    public function test_telemetry_includes_reconciliation_and_audits_analysis(): void
    {
        $eventId = $this->seedEvent();

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/admin/events/'.$eventId.'/telemetry')
            ->assertOk()
            ->assertJsonPath('data.reconciliation.summary.has_findings', true)
            ->assertJsonFragment(['code' => 'missing_graph_link']);

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/admin/reconciliation/events/'.$eventId.'/analyze')
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'reconciliation_analyzed',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
        ]);
    }

    private ?string $accountId = null;

    /**
     * @param array<string, mixed> $metadata
     */
    private function seedEvent(array $metadata = [], bool $deleted = false, string $sourceSystem = 'calendar_global', string $ownerEmail = 'reconcile@example.test'): string
    {
        $this->accountId ??= (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $now = now();

        if (! DB::table('calendar_accounts')->where('id', $this->accountId)->exists()) {
            DB::table('calendar_accounts')->insert([
                'id' => $this->accountId,
                'source_system' => $sourceSystem,
                'owner_email' => $ownerEmail,
                'provider' => 'microsoft_graph',
                'provider_account_id' => $ownerEmail,
                'sync_enabled' => true,
                'team_code' => 'team-a',
                'team_name' => 'Equipe A',
                'sector_code' => 'sector-a',
                'sector_name' => 'Setor A',
                'organization_resolution_status' => 'resolved',
                'organization_resolution_source' => 'entra_group',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $this->accountId,
            'owner_email' => $ownerEmail,
            'team_code' => 'team-a',
            'team_name' => 'Equipe A',
            'sector_code' => 'sector-a',
            'sector_name' => 'Setor A',
            'organization_resolution_status' => 'resolved',
            'authority' => 'internal_optional_publication',
            'source_system' => $sourceSystem,
            'title' => 'Evento reconcile',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => $deleted ? $now : null,
        ]);

        return $eventId;
    }

    private function seedJob(string $eventId, string $status, mixed $createdAt = null, mixed $startedAt = null, string $jobType = 'graph_event_update'): string
    {
        $jobId = (string) Str::uuid();
        $createdAt ??= now();

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => $jobType,
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $this->accountId,
            'started_at' => $startedAt,
            'finished_at' => $status === 'failed' || $status === 'completed' ? $createdAt : null,
            'processed_count' => $status === 'completed' ? 1 : 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'error_code' => $status === 'failed' ? 'GRAPH_ERROR' : null,
            'error_message' => $status === 'failed' ? 'Graph failed' : null,
            'payload' => json_encode(['event_id' => $eventId, 'calendar_account_id' => $this->accountId], JSON_THROW_ON_ERROR),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $jobId;
    }

    private function linkEvent(string $eventId, string $status): void
    {
        DB::table('event_links')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-'.(string) Str::uuid(),
            'link_status' => $status,
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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

    private function seedScopedEvent(string $ownerEmail, ?string $teamCode, ?string $sectorCode): string
    {
        $accountId = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $now = now();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => $ownerEmail,
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'sync_enabled' => true,
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Equipe '.$teamCode : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Setor '.$sectorCode : null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Equipe '.$teamCode : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Setor '.$sectorCode : null,
            'organization_resolution_status' => 'resolved',
            'authority' => 'internal_optional_publication',
            'source_system' => 'calendar_global',
            'title' => 'Evento reconcile scoped',
            'starts_at' => '2026-04-08T10:00:00+00:00',
            'ends_at' => '2026-04-08T11:00:00+00:00',
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $eventId;
    }

    /**
     * @return array<string, string>
     */
    private function calendarAccountHeaders(string $email, string $profile): array
    {
        $accountId = DB::table('calendar_accounts')->where('owner_email', $email)->value('id');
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

    private function seedOperationsAdminRole(): void
    {
        $roleId = (string) Str::uuid();

        DB::table('admin_roles')->insert([
            'id' => $roleId,
            'name' => 'operations_admin',
            'display_name' => 'Administrador operacional',
            'description' => 'Role local de teste com permissoes operacionais sem platform_admin.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([
            'admin.dashboard.read',
            'admin.health.read',
            'admin.events.read',
            'admin.events.inspect',
            'admin.events.reprocess',
            'admin.events.rehydrate',
            'admin.events.repair',
            'admin.reconciliation.read',
            'admin.reconciliation.execute',
            'admin.reconciliation.ignore',
            'admin.graph.read',
            'admin.jobs.read',
            'admin.jobs.retry',
            'admin.audit.read',
            'admin.sync.read',
            'admin.sync.execute',
        ] as $permission) {
            DB::table('admin_role_permissions')->insert([
                'id' => (string) Str::uuid(),
                'role_id' => $roleId,
                'permission' => $permission,
                'created_at' => now(),
            ]);
        }
    }
}
