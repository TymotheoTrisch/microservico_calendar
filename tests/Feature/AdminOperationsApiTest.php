<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminOperationsApiTest extends TestCase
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

    public function test_admin_can_read_operational_modules(): void
    {
        $accountId = (string) Str::uuid();
        $jobId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'admin-ops@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'admin-ops@example.test',
            'sync_enabled' => true,
            'team_code' => 'team-a',
            'team_name' => 'Equipe A',
            'sector_code' => 'sector-support',
            'sector_name' => 'Setor Suporte',
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => 'failed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'processed_count' => 0,
            'failed_count' => 1,
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Bearer secret-value should be masked',
            'payload' => json_encode(['calendar_account_id' => $accountId, 'Authorization' => 'Bearer secret']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'sync_incremental_account',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'client_secret=abc',
            'payload' => json_encode(['token' => 'secret']),
            'retryable' => true,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'request_id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'source_system' => 'calendar_global',
            'operation_type' => 'sync_incremental_account',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
            'provider' => 'microsoft_graph',
            'status' => 'failed',
            'metadata' => json_encode(['Authorization' => 'Bearer secret']),
            'created_at' => now(),
        ]);

        $token = $this->adminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/sync-status')->assertOk()->assertJsonPath('data.failed_jobs', 1);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/calendar-accounts')->assertOk()->assertJsonPath('data.items.0.owner_email', 'admin-ops@example.test');
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/jobs')->assertOk()->assertJsonPath('data.items.0.id', $jobId);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/integration-errors')->assertOk()->assertJsonPath('data.items.0.error_code', 'GRAPH_ERROR');
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/audit-logs')->assertOk()->assertJsonFragment(['entity_id' => $accountId]);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/organization')->assertOk()->assertJsonPath('data.teams.0.team_code', 'team-a');
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/entra-configuration')->assertOk()->assertJsonPath('data.secrets_visible', false);
    }

    public function test_admin_operations_require_permission(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['developer_observer']);

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->getJson('/api/admin/jobs')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');
    }

    public function test_job_detail_requires_permission_and_sanitizes_payload(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['developer_observer']);
        $jobId = $this->seedAccountAndJob(status: 'failed');

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->getJson('/api/admin/jobs/'.$jobId)
            ->assertForbidden();

        config()->set('admin.auth.bootstrap_roles', ['platform_admin']);

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->getJson('/api/admin/jobs/'.$jobId)
            ->assertOk()
            ->assertJsonPath('data.job.id', $jobId)
            ->assertJsonMissing(['Bearer secret']);
    }

    public function test_reprocess_completed_job_is_blocked(): void
    {
        $jobId = $this->seedAccountAndJob(status: 'completed');

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->postJson('/api/admin/jobs/'.$jobId.'/reprocess')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.sync_job_not_reprocessable');
    }

    public function test_admin_account_sync_actions_create_jobs_and_validate_range(): void
    {
        Bus::fake();

        $accountId = $this->seedAccount();
        $token = $this->adminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-full')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_full');

        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_full_account',
            'status' => 'pending',
        ]);

        DB::table('sync_jobs')->where('calendar_account_id', $accountId)->update(['status' => 'completed']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-incremental')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_incremental');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-range', [
                'starts_at' => now()->addDay()->toIso8601String(),
                'ends_at' => now()->toIso8601String(),
            ])
            ->assertUnprocessable();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-range', [
                'starts_at' => now()->toIso8601String(),
                'ends_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_range');
    }

    public function test_recover_account_requires_permission(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['operations_viewer']);
        $accountId = $this->seedAccount();

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/recover')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');
    }

    public function test_event_reprocess_locates_latest_failed_job_and_audits(): void
    {
        Bus::fake();

        $accountId = $this->seedAccount();
        $eventId = $this->seedEvent($accountId);
        $failedJobId = $this->seedJob($accountId, 'failed', ['event_id' => $eventId]);

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->postJson('/api/admin/events/'.$eventId.'/reprocess')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'admin_event_reprocess');

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_event_reprocess_request',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'sync_incremental_account',
            'status' => 'pending',
            'calendar_account_id' => $accountId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'sync_reprocess_request',
            'entity_id' => DB::table('sync_jobs')->where('id', '!=', $failedJobId)->where('status', 'pending')->value('id'),
        ]);
    }

    public function test_event_reprocess_blocks_without_failed_job(): void
    {
        $accountId = $this->seedAccount();
        $eventId = $this->seedEvent($accountId);

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->postJson('/api/admin/events/'.$eventId.'/reprocess')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.event_reprocess_not_available');
    }

    public function test_event_rehydrate_creates_job_and_repair_publication_is_blocked(): void
    {
        Bus::fake();

        $accountId = $this->seedAccount();
        $eventId = $this->seedEvent($accountId);
        $token = $this->adminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/events/'.$eventId.'/rehydrate')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'admin_event_rehydrate');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'admin_event_rehydrate',
            'status' => 'pending',
            'calendar_account_id' => $accountId,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/events/'.$eventId.'/repair-publication')
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'blocked')
            ->assertJsonPath('data.error_code', 'ADMIN_REPAIR_PUBLICATION_UNSAFE');
    }

    private function adminToken(): string
    {
        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }

    private function seedAccount(): string
    {
        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'ops-account@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'ops-account@example.test',
            'sync_enabled' => true,
            'team_code' => 'team-a',
            'team_name' => 'Equipe A',
            'sector_code' => 'sector-support',
            'sector_name' => 'Setor Suporte',
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $accountId;
    }

    private function seedEvent(string $accountId): string
    {
        $eventId = (string) Str::uuid();

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => 'ops-account@example.test',
            'team_code' => 'team-a',
            'team_name' => 'Equipe A',
            'sector_code' => 'sector-support',
            'sector_name' => 'Setor Suporte',
            'organization_resolution_status' => 'resolved',
            'event_type' => 'meeting',
            'authority' => 'internal',
            'source_system' => 'calendar_global',
            'title' => 'Evento operacional',
            'starts_at' => now(),
            'ends_at' => now()->addHour(),
            'timezone' => 'America/Sao_Paulo',
            'status' => 'active',
            'metadata' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $eventId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function seedJob(string $accountId, string $status, array $payload = []): string
    {
        $jobId = (string) Str::uuid();

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'processed_count' => $status === 'completed' ? 1 : 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'error_code' => $status === 'failed' ? 'GRAPH_ERROR' : null,
            'error_message' => $status === 'failed' ? 'Authorization: Bearer secret' : null,
            'payload' => json_encode(array_merge(['calendar_account_id' => $accountId, 'Authorization' => 'Bearer secret'], $payload)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $jobId;
    }

    private function seedAccountAndJob(string $status): string
    {
        $accountId = $this->seedAccount();

        return $this->seedJob($accountId, $status);
    }
}
