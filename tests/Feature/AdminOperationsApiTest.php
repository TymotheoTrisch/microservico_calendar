<?php

namespace Tests\Feature;

use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Application\Auth\DTOs\EntraUserClaims;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Security\AppEntraUserTokenValidator;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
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
        config()->set('admin.dashboard.cache_seconds', 0);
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

        $auditLogId = (string) Str::uuid();
        DB::table('audit_logs')->insert([
            'id' => $auditLogId,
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

        $this->withAdminSession($token)
            ->getJson('/api/admin/sync-status')
            ->assertOk()
            ->assertJsonPath('data.failed_jobs', 1)
            ->assertJsonPath('data.last_job.payload', null);
        $this->withAdminSession($token)
            ->getJson('/api/admin/sync-status/accounts?sync_enabled=enabled&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.items.0.owner_email', 'admin-ops@example.test')
            ->assertJsonPath('data.items.0.latest_job.status', 'failed')
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.latest_job.payload', null);
        $this->withAdminSession($token)->getJson('/api/admin/calendar-accounts')->assertOk()->assertJsonPath('data.items.0.owner_email', 'admin-ops@example.test');
        $this->withAdminSession($token)
            ->getJson('/api/admin/jobs')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $jobId)
            ->assertJsonPath('data.items.0.payload', null);
        $this->withAdminSession($token)
            ->getJson('/api/admin/integration-errors')
            ->assertOk()
            ->assertJsonPath('data.items.0.error_code', 'GRAPH_ERROR')
            ->assertJsonMissingPath('data.items.0.payload');
        $this->withAdminSession($token)
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonFragment(['entity_id' => $accountId])
            ->assertJsonMissingPath('data.items.0.metadata');
        $this->withAdminSession($token)
            ->getJson('/api/admin/audit-logs/'.$auditLogId)
            ->assertOk()
            ->assertJsonStructure(['data' => ['metadata']])
            ->assertJsonMissing(['Bearer secret']);
        $this->withAdminSession($token)->getJson('/api/admin/organization')->assertOk()->assertJsonPath('data.teams.0.team_code', 'team-a');
        config()->set('admin.entra.expected_audience', 'admin-api-audience');
        config()->set('admin.entra.jwks_cache_seconds', 1234);
        config()->set('services.entra_organization.group_classification_rules', [
            ['type' => 'team', 'name_prefix' => 'Equipe '],
            ['type' => 'sector', 'name_prefix' => 'Setor '],
        ]);
        $this->withAdminSession($token)
            ->getJson('/api/admin/entra-configuration')
            ->assertOk()
            ->assertJsonPath('data.secrets_visible', false)
            ->assertJsonPath('data.jwt_audience_configured', true)
            ->assertJsonPath('data.jwks_cache_seconds', 1234)
            ->assertJsonPath('data.organization_resolution.team_prefixes.0', 'Equipe')
            ->assertJsonPath('data.organization_resolution.sector_prefixes.0', 'Setor')
            ->assertJsonCount(2, 'data.organization_resolution.rules');
    }

    public function test_sync_status_summary_does_not_inherit_account_list_ordering(): void
    {
        DB::table('calendar_accounts')->insert([
            'id' => (string) Str::uuid(),
            'source_system' => 'calendar_global',
            'owner_email' => 'ordered-sync-summary@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'ordered-sync-summary@example.test',
            'sync_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $sql = mb_strtolower($query->sql);

            if (str_contains($sql, 'sum(case when') && str_contains($sql, ' as attention')) {
                $queries[] = $sql;
            }
        });

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/sync-status/accounts?sync_enabled=enabled&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 1);

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('order by "owner_email"', $sql);
            $this->assertStringNotContainsString('order by owner_email', $sql);
        }
    }

    public function test_calendar_accounts_listing_uses_only_latest_job_and_checkpoint_per_account(): void
    {
        $accountId = $this->seedAccount(ownerEmail: 'heavy.history@example.test');

        for ($index = 0; $index < 150; $index++) {
            DB::table('sync_jobs')->insert([
                'id' => (string) Str::uuid(),
                'job_type' => 'sync_incremental_account',
                'source_system' => 'calendar_global',
                'status' => $index === 149 ? 'failed' : 'completed',
                'provider' => 'microsoft_graph',
                'calendar_account_id' => $accountId,
                'processed_count' => $index,
                'failed_count' => $index === 149 ? 1 : 0,
                'error_code' => $index === 149 ? 'GRAPH_ERROR' : null,
                'error_message' => $index === 149 ? 'latest failure' : null,
                'payload' => json_encode(['calendar_account_id' => $accountId]),
                'created_at' => now()->subMinutes(150 - $index),
                'updated_at' => now()->subMinutes(150 - $index),
            ]);
        }

        for ($index = 0; $index < 40; $index++) {
            DB::table('sync_checkpoints')->insert([
                'id' => (string) Str::uuid(),
                'calendar_account_id' => $accountId,
                'provider' => 'microsoft_graph',
                'checkpoint_key' => 'delta-'.$index,
                'checkpoint_token' => 'token-'.$index,
                'metadata' => json_encode(['checkpoint_status' => $index === 39 ? 'valid' : 'stale']),
                'synced_at' => now()->subMinutes(40 - $index),
                'created_at' => now()->subMinutes(40 - $index),
                'updated_at' => now()->subMinutes(40 - $index),
            ]);
        }

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/calendar-accounts?owner_email=heavy.history@example.test')
            ->assertOk()
            ->assertJsonPath('data.items.0.latest_job.status', 'failed')
            ->assertJsonPath('data.items.0.latest_job.payload', null)
            ->assertJsonPath('data.items.0.checkpoint.checkpoint_status', 'valid')
            ->assertJsonPath('data.items.0.checkpoint.has_token', true)
            ->assertJsonMissingPath('data.items.0.checkpoint.metadata');
    }

    public function test_calendar_account_options_are_lightweight(): void
    {
        $accountId = $this->seedAccount(ownerEmail: 'option.account@example.test');
        $this->seedJob($accountId, 'failed');

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/calendar-accounts/options?search=option.account&per_page=25')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $accountId)
            ->assertJsonPath('data.items.0.owner_email', 'option.account@example.test')
            ->assertJsonMissingPath('data.items.0.latest_job')
            ->assertJsonMissingPath('data.items.0.checkpoint')
            ->assertJsonMissingPath('data.items.0.admin_governance');
    }

    public function test_calendar_accounts_explain_organization_group_conflicts(): void
    {
        $accountId = $this->seedAccount(ownerEmail: 'organization.conflict@example.test');
        DB::table('calendar_accounts')->where('id', $accountId)->update([
            'team_code' => null,
            'team_name' => null,
            'sector_code' => null,
            'sector_name' => null,
            'organization_resolution_status' => 'pending',
            'organization_resolution_source' => 'unresolved',
            'external_identifiers' => json_encode([
                'entra_group_conflict' => [
                    'team_groups' => [['id' => 'team-a', 'name' => 'Equipe A']],
                    'sector_groups' => [
                        ['id' => 'sector-a', 'name' => 'Setor A'],
                        ['id' => 'sector-b', 'name' => 'Setor B'],
                    ],
                ],
                'entra_group_last_sync' => [
                    'status' => 'conflict',
                    'groups_found' => 7,
                    'sector_resolution_strategy' => 'mail_enabled_security_group',
                ],
            ]),
        ]);

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/calendar-accounts?owner_email=organization.conflict@example.test')
            ->assertOk()
            ->assertJsonPath('data.items.0.organization_diagnostics.code', 'multiple_groups')
            ->assertJsonPath('data.items.0.organization_diagnostics.has_multiple_groups', true)
            ->assertJsonPath('data.items.0.organization_diagnostics.team_groups.0.name', 'Equipe A')
            ->assertJsonPath('data.items.0.organization_diagnostics.sector_groups.1.name', 'Setor B')
            ->assertJsonPath('data.items.0.organization_diagnostics.groups_found', 7);
    }

    public function test_admin_operations_require_permission(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['developer_observer']);

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/jobs')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.permission_denied');
    }

    public function test_job_detail_requires_permission_and_sanitizes_payload(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['developer_observer']);
        $jobId = $this->seedAccountAndJob(status: 'failed');

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/jobs/'.$jobId)
            ->assertForbidden();

        config()->set('admin.auth.bootstrap_roles', ['platform_admin']);

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/jobs/'.$jobId)
            ->assertOk()
            ->assertJsonPath('data.job.id', $jobId)
            ->assertJsonMissing(['Bearer secret']);
    }

    public function test_reprocess_completed_job_is_blocked(): void
    {
        $jobId = $this->seedAccountAndJob(status: 'completed');

        $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/jobs/'.$jobId.'/reprocess')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.sync_job_not_reprocessable');
    }

    public function test_admin_account_sync_actions_create_jobs_and_validate_range(): void
    {
        Bus::fake();

        $accountId = $this->seedAccount();
        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-full')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_full');

        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_full_account',
            'status' => 'pending',
        ]);

        DB::table('sync_jobs')->where('calendar_account_id', $accountId)->update(['status' => 'completed']);

        $this->withAdminSession($token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-incremental')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_incremental');

        $this->withAdminSession($token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-range', [
                'starts_at' => now()->addDay()->toIso8601String(),
                'ends_at' => now()->toIso8601String(),
            ])
            ->assertUnprocessable();

        $this->withAdminSession($token)
            ->postJson('/api/admin/calendar-accounts/'.$accountId.'/sync-range', [
                'starts_at' => now()->toIso8601String(),
                'ends_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_range');
    }

    public function test_calendar_user_profile_controls_own_sync_actions(): void
    {
        Bus::fake();

        $readOnlyAccountId = $this->seedAccount(ownerEmail: 'read.only@example.test');
        $readOnlyToken = $this->tokenForScopedUser('read.only@example.test', 'own_read_only');

        $this->withAdminSession($readOnlyToken)
            ->postJson('/api/admin/calendar-accounts/'.$readOnlyAccountId.'/sync-incremental')
            ->assertForbidden();

        $writeAccountId = $this->seedAccount(ownerEmail: 'write.own@example.test');
        $writeToken = $this->tokenForScopedUser('write.own@example.test', 'own_read_write');

        $this->withAdminSession($writeToken)
            ->postJson('/api/admin/calendar-accounts/'.$writeAccountId.'/sync-incremental')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'sync_incremental');
    }

    public function test_calendar_access_profiles_are_stored_on_calendar_accounts_and_resolve_governance(): void
    {
        Bus::fake();

        $ownAccountId = $this->seedAccount(ownerEmail: 'team.reader@example.test', teamCode: 'team-scope', sectorCode: 'sector-scope');
        $teamAccountId = $this->seedAccount(ownerEmail: 'team.peer@example.test', teamCode: 'team-scope', sectorCode: 'sector-other');
        $sectorAccountId = $this->seedAccount(ownerEmail: 'sector.peer@example.test', teamCode: 'team-other', sectorCode: 'sector-scope');
        $outsideAccountId = $this->seedAccount(ownerEmail: 'outside.scope@example.test', teamCode: 'team-other', sectorCode: 'sector-other');

        $readToken = $this->tokenForScopedUser('team.reader@example.test', 'own_write_team_sector_read');
        $this->withAdminSession($readToken)
            ->patchJson('/api/admin/calendar-accounts/'.$ownAccountId.'/access-profile', [
                'calendar_access_profile' => 'own_write_team_sector_read',
            ])
            ->assertNotFound();

          $response = $this->withAdminSession($readToken)
            ->getJson('/api/admin/calendar-accounts?include_governance=1')
            ->assertOk();

        $this->assertFalse(Schema::hasColumn('calendar_accounts', 'admin_access_profile_id'));
        $firstAccount = $response->json('data.items.0');
        $this->assertArrayNotHasKey('admin_access_profile_id', $firstAccount);
        $this->assertArrayNotHasKey('legacy_admin_access_profile_id', $firstAccount);
        $this->assertArrayHasKey('calendar_access_profile', $firstAccount);

        $ids = array_column($response->json('data.items'), 'id');
        $this->assertContains($ownAccountId, $ids);
        $this->assertContains($teamAccountId, $ids);
        $this->assertContains($sectorAccountId, $ids);
        $this->assertNotContains($outsideAccountId, $ids);

        $teamItem = collect($response->json('data.items'))->firstWhere('id', $teamAccountId);
        $reader = collect($teamItem['admin_governance']['readers'])->firstWhere('owner_email', 'team.reader@example.test');
        $this->assertNotNull($reader);
        $this->assertContains('team', $reader['read_sources']);
        $this->assertFalse((bool) collect($teamItem['admin_governance']['writers'])->firstWhere('admin_email', 'team.reader@example.test'));

        $this->withAdminSession($readToken)
            ->getJson('/api/admin/calendar-accounts?owner_email=team.reader@example.test&include_governance=1')
            ->assertOk()
            ->assertJsonPath('data.items.0.admin_governance.current_admin.can_write', true)
            ->assertJsonPath('data.items.0.current_operator_access.source', 'own');

        $this->withAdminSession($readToken)
            ->getJson('/api/admin/calendar-accounts?owner_email=outside.scope@example.test')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withAdminSession($readToken)
            ->postJson('/api/admin/calendar-accounts/'.$ownAccountId.'/sync-incremental')
            ->assertAccepted();

        $this->withAdminSession($readToken)
            ->postJson('/api/admin/calendar-accounts/'.$teamAccountId.'/sync-incremental')
            ->assertNotFound();

        $ownWriteTeamReadAccountId = $this->seedAccount(ownerEmail: 'team.read.only@example.test', teamCode: 'team-scope', sectorCode: 'sector-scope');
        $ownWriteTeamReadToken = $this->tokenForScopedUser('team.read.only@example.test', 'own_write_team_read');
        $this->withAdminSession($ownWriteTeamReadToken)
            ->getJson('/api/admin/calendar-accounts?owner_email=team.peer@example.test')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $teamAccountId)
            ->assertJsonPath('data.items.0.current_operator_access.can_read', true)
            ->assertJsonPath('data.items.0.current_operator_access.can_operate', false)
            ->assertJsonPath('data.items.0.current_operator_access.source', 'team');
        $this->withAdminSession($ownWriteTeamReadToken)
            ->postJson('/api/admin/calendar-accounts/'.$ownWriteTeamReadAccountId.'/sync-incremental')
            ->assertAccepted();
        $this->withAdminSession($ownWriteTeamReadToken)
            ->postJson('/api/admin/calendar-accounts/'.$teamAccountId.'/sync-incremental')
            ->assertNotFound();

        $writerOwnAccountId = $this->seedAccount(ownerEmail: 'team.writer@example.test', teamCode: 'team-scope', sectorCode: 'sector-scope');
        $writeToken = $this->tokenForScopedUser('team.writer@example.test', 'own_write_team_sector_write');

        $this->withAdminSession($writeToken)
            ->postJson('/api/admin/calendar-accounts/'.$teamAccountId.'/sync-full')
            ->assertAccepted();

        $noScopeOwnAccountId = $this->seedAccount(ownerEmail: 'no.scope@example.test', teamCode: null, sectorCode: null);
        $noScopePeerAccountId = $this->seedAccount(ownerEmail: 'no.scope.peer@example.test', teamCode: 'team-scope', sectorCode: 'sector-scope');
        $noScopeToken = $this->tokenForScopedUser('no.scope@example.test', 'own_write_team_sector_write');
        $noScopeIds = array_column(
            $this->withAdminSession($noScopeToken)
                ->getJson('/api/admin/calendar-accounts')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($noScopeOwnAccountId, $noScopeIds);
        $this->assertNotContains($noScopePeerAccountId, $noScopeIds);

        $platformToken = $this->adminToken();
        $platformIds = array_column(
            $this->withAdminSession($platformToken)
                ->getJson('/api/admin/calendar-accounts')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($outsideAccountId, $platformIds);
        $platformAccount = $this->withAdminSession($platformToken)
            ->getJson('/api/admin/calendar-accounts?owner_email=outside.scope@example.test')
            ->assertOk()
            ->json('data.items.0');
        $this->assertSame('platform_admin', $platformAccount['current_operator_access']['source']);

        $this->withAdminSession($platformToken)
            ->getJson('/api/admin/security/calendar-access-profiles')
            ->assertOk()
            ->assertJsonFragment([
                'code' => 'own_write_team_read',
                'name' => 'Propria escrita + equipe leitura',
            ])
            ->assertJsonMissing(['code' => 'platform_admin_all']);
    }

    public function test_operational_logs_jobs_and_reprocess_are_available_to_admin_orchestrator(): void
    {
        Bus::fake();

        $ownAccountId = $this->seedAccount(ownerEmail: 'ops.scoped@example.test');
        $foreignAccountId = $this->seedAccount(ownerEmail: 'ops.foreign@example.test', teamCode: 'team-foreign', sectorCode: 'sector-foreign');
        $ownJobId = $this->seedJob($ownAccountId, 'failed');
        $foreignJobId = $this->seedJob($foreignAccountId, 'failed');
        $ownErrorId = $this->seedIntegrationError($ownAccountId);
        $foreignErrorId = $this->seedIntegrationError($foreignAccountId);
        $ownAuditId = $this->seedAuditLog($ownAccountId);
        $foreignAuditId = $this->seedAuditLog($foreignAccountId);
        $token = $this->tokenForScopedUser('ops.scoped@example.test', 'own_read_write');

        $jobIds = array_column(
            $this->withAdminSession($token)
                ->getJson('/api/admin/jobs')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($ownJobId, $jobIds);
        $this->assertNotContains($foreignJobId, $jobIds);

        $this->withAdminSession($token)
            ->getJson('/api/admin/jobs/'.$foreignJobId)
            ->assertNotFound();

        $this->withAdminSession($token)
            ->postJson('/api/admin/jobs/'.$foreignJobId.'/reprocess')
            ->assertNotFound();

        $errorIds = array_column(
            $this->withAdminSession($token)
                ->getJson('/api/admin/integration-errors')
                ->assertOk()
                ->json('data.items'),
            'id',
        );
        $this->assertContains($ownErrorId, $errorIds);
        $this->assertNotContains($foreignErrorId, $errorIds);

        $auditIds = array_column(
            $this->withAdminSession($token)
                ->getJson('/api/admin/audit-logs')
                ->assertOk()
                ->json('data.items'),
            'id',
        );
        $this->assertContains($ownAuditId, $auditIds);
        $this->assertNotContains($foreignAuditId, $auditIds);

        $auditItem = $this->withAdminSession($token)
            ->getJson('/api/admin/audit-logs?per_page=1')
            ->assertOk()
            ->assertJsonMissingPath('data.items.0.metadata')
            ->json('data.items.0');
        $this->assertArrayHasKey('duration_ms', $auditItem);
        $this->withAdminSession($token)
            ->getJson('/api/admin/audit-logs/'.$auditItem['id'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['metadata']])
            ->assertJsonMissing(['Bearer secret']);
    }

    public function test_admin_can_update_consumer_registration_scopes_operations_and_grants(): void
    {
        $consumerId = (string) Str::uuid();
        DB::table('api_consumers')->insert([
            'id' => $consumerId,
            'consumer_id' => 'external_system',
            'display_name' => 'External System',
            'entra_app_id' => 'old-app-id',
            'source_system' => 'home_office',
            'enabled' => true,
            'allow_all_accounts' => false,
            'description' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('api_consumer_scopes')->insert([
            'id' => (string) Str::uuid(),
            'consumer_id' => $consumerId,
            'scope' => 'events.read',
            'created_at' => now(),
        ]);
        $activeSessionId = (string) Str::uuid();
        DB::table('auth_sessions')->insert([
            'id' => $activeSessionId,
            'token_hash' => hash('sha256', 'consumer-session-token'),
            'subject_type' => 'trusted_service',
            'subject_id' => $consumerId,
            'api_consumer_id' => $consumerId,
            'calendar_account_id' => null,
            'source_system' => 'home_office',
            'auth_mode' => 'trusted_application',
            'permissions' => json_encode(['events.read']),
            'scopes' => json_encode(['events.read']),
            'actor_metadata' => json_encode(['consumer_id' => 'external_system', 'operations' => ['events.read']]),
            'issued_at' => now(),
            'expires_at' => now()->addHour(),
            'refresh_expires_at' => now()->addHours(2),
            'session_chain_id' => $activeSessionId,
            'parent_session_id' => null,
            'absolute_expires_at' => now()->addDay(),
            'revoked_at' => null,
            'revoked_reason' => null,
            'last_seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withAdminSession($this->adminToken())
            ->patchJson('/api/admin/consumers/'.$consumerId, [
                'display_name' => 'External System Updated',
                'entra_app_id' => 'new-app-id',
                'source_system' => 'calendar_global',
                'enabled' => false,
                'allow_all_accounts' => true,
                'description' => 'Atualizado pelo painel.',
                'scopes' => ['events.read', 'events.write', 'events.read'],
                'operations' => ['events.read', 'events.create'],
                'grants' => [
                    ['grant_type' => 'owner_email', 'grant_value' => 'user@example.test'],
                    ['grant_type' => 'team_code', 'grant_value' => 'team-a'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.consumer.display_name', 'External System Updated')
            ->assertJsonPath('data.consumer.enabled', false)
            ->assertJsonPath('data.consumer.allow_all_accounts', true)
            ->assertJsonPath('data.consumer.scopes.0', 'events.read')
            ->assertJsonPath('data.consumer.scopes.1', 'events.write');

        $this->assertDatabaseHas('api_consumers', [
            'id' => $consumerId,
            'display_name' => 'External System Updated',
            'entra_app_id' => 'new-app-id',
            'source_system' => 'calendar_global',
            'enabled' => false,
            'allow_all_accounts' => true,
        ]);
        $this->assertDatabaseHas('auth_sessions', [
            'id' => $activeSessionId,
            'revoked_reason' => 'consumer_source_system_changed',
        ]);
        $this->assertSame(['events.read', 'events.write'], DB::table('api_consumer_scopes')->where('consumer_id', $consumerId)->orderBy('scope')->pluck('scope')->all());
        $this->assertSame(['events.create', 'events.read'], DB::table('api_consumer_operations')->where('consumer_id', $consumerId)->orderBy('operation')->pluck('operation')->all());
        $this->assertDatabaseHas('api_consumer_grants', [
            'consumer_id' => $consumerId,
            'grant_type' => 'owner_email',
            'grant_value' => 'user@example.test',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_consumer_updated',
            'entity_type' => 'api_consumer',
            'entity_id' => $consumerId,
        ]);
    }

    public function test_disabling_consumer_revokes_active_operational_sessions(): void
    {
        $consumerId = (string) Str::uuid();
        DB::table('api_consumers')->insert([
            'id' => $consumerId,
            'consumer_id' => 'external_system',
            'display_name' => 'External System',
            'entra_app_id' => 'external-app-id',
            'source_system' => 'external_system',
            'enabled' => true,
            'allow_all_accounts' => true,
            'description' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('api_consumer_scopes')->insert([
            'id' => (string) Str::uuid(),
            'consumer_id' => $consumerId,
            'scope' => 'events.read',
            'created_at' => now(),
        ]);
        DB::table('api_consumer_operations')->insert([
            'id' => (string) Str::uuid(),
            'consumer_id' => $consumerId,
            'operation' => 'events.read',
            'created_at' => now(),
        ]);

        $sessionId = (string) Str::uuid();
        DB::table('auth_sessions')->insert([
            'id' => $sessionId,
            'token_hash' => hash('sha256', 'consumer-session-token'),
            'subject_type' => 'trusted_service',
            'subject_id' => $consumerId,
            'api_consumer_id' => $consumerId,
            'calendar_account_id' => null,
            'source_system' => 'external_system',
            'auth_mode' => 'trusted_application',
            'permissions' => json_encode(['events.read']),
            'scopes' => json_encode(['events.read']),
            'actor_metadata' => json_encode(['consumer_id' => 'external_system', 'operations' => ['events.read']]),
            'issued_at' => now(),
            'expires_at' => now()->addHour(),
            'refresh_expires_at' => now()->addHours(2),
            'session_chain_id' => $sessionId,
            'parent_session_id' => null,
            'absolute_expires_at' => now()->addDay(),
            'revoked_at' => null,
            'revoked_reason' => null,
            'last_seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withAdminSession($this->adminToken())
            ->patchJson('/api/admin/consumers/'.$consumerId, [
                'display_name' => 'External System',
                'entra_app_id' => 'external-app-id',
                'source_system' => 'external_system',
                'enabled' => false,
                'allow_all_accounts' => true,
                'description' => null,
                'scopes' => ['events.read'],
                'operations' => ['events.read'],
                'grants' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.consumer.enabled', false);

        $this->assertDatabaseHas('auth_sessions', [
            'id' => $sessionId,
            'revoked_reason' => 'consumer_disabled',
        ]);
    }

    public function test_consumers_can_be_filtered_by_access_mode(): void
    {
        $allAccountsId = (string) Str::uuid();
        $grantLimitedId = (string) Str::uuid();

        foreach ([[$allAccountsId, 'all_accounts_consumer', true], [$grantLimitedId, 'grant_limited_consumer', false]] as [$id, $consumerId, $allowAll]) {
            DB::table('api_consumers')->insert([
                'id' => $id,
                'consumer_id' => $consumerId,
                'display_name' => $consumerId,
                'entra_app_id' => $consumerId.'-app-id',
                'source_system' => 'home_office',
                'enabled' => true,
                'allow_all_accounts' => $allowAll,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/consumers?access_mode=all_accounts')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $allAccountsId);

        $this->withAdminSession($token)
            ->getJson('/api/admin/consumers?access_mode=grants')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $grantLimitedId);
    }

    public function test_admin_can_create_consumer_and_manage_local_credentials(): void
    {
        $token = $this->adminToken();

        $created = $this->withAdminSession($token)
            ->postJson('/api/admin/consumers', [
                'consumer_id' => 'external_partner',
                'display_name' => 'External Partner',
                'entra_app_id' => null,
                'source_system' => 'external_partner',
                'enabled' => true,
                'allow_all_accounts' => false,
                'description' => 'Integração externa cadastrada pelo painel.',
                'scopes' => ['events.read', 'sync.read'],
                'operations' => ['events.read', 'sync.read'],
                'grants' => [
                    ['grant_type' => 'owner_email', 'grant_value' => 'partner@example.test'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.consumer.consumer_id', 'external_partner')
            ->assertJsonPath('data.consumer.source_system', 'external_partner');
        $generatedIdentifier = (string) $created->json('data.consumer.entra_app_id');
        $this->assertMatchesRegularExpression('/^local:[0-9a-f-]{36}$/', $generatedIdentifier);
        $this->assertNotSame('local:external_partner', $generatedIdentifier);

        $consumerId = (string) $created->json('data.consumer.id');

        $credential = $this->withAdminSession($token)
            ->postJson('/api/admin/consumers/'.$consumerId.'/credentials', [
                'name' => 'Homologacao',
                'expires_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.credential.status', 'active')
            ->assertJsonMissingPath('data.credential.secret_hash');

        $clientSecret = (string) $credential->json('data.client_secret');
        $credentialId = (string) $credential->json('data.credential.credential_id');
        $this->assertNotSame('', $clientSecret);
        $this->assertDatabaseMissing('api_consumer_credentials', ['secret_hash' => $clientSecret]);

        $this->withAdminSession($token)
            ->getJson('/api/admin/consumers/'.$consumerId.'/credentials')
            ->assertOk()
            ->assertJsonPath('data.items.0.credential_id', $credentialId)
            ->assertJsonMissingPath('data.items.0.secret_hash')
            ->assertJsonMissing(['client_secret' => $clientSecret]);

        $this->withAdminSession($token)
            ->postJson('/api/admin/consumers/'.$consumerId.'/credentials/'.$credentialId.'/revoke', [
                'reason' => 'Rotacao solicitada.',
            ])
            ->assertOk()
            ->assertJsonPath('data.credential.status', 'revoked');

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_consumer_credential_created',
            'entity_type' => 'api_consumer_credential',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_consumer_credential_revoked',
            'entity_type' => 'api_consumer_credential',
        ]);
    }

    public function test_admin_operational_token_tool_can_be_disabled_by_configuration(): void
    {
        config()->set('admin.auth.operational_token_test.enabled', false);

        $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/security/operational-token-test', [
                'credential_id' => 'credential-id',
                'client_secret' => 'client-secret',
                'source_system' => 'home_office',
                'user_assertion' => [
                    'provider' => 'microsoft_entra',
                    'token_type' => 'id_token',
                    'token' => 'id-token',
                ],
                'assertion_username' => 'leader@example.test',
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'admin.operational_token_test_disabled');

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_operational_token_test_blocked',
            'status' => 'blocked',
            'error_code' => 'ADMIN_OPERATIONAL_TOKEN_TEST_DISABLED',
        ]);
    }

    public function test_admin_operational_token_tool_audits_without_sensitive_payload(): void
    {
        config()->set('admin.auth.operational_token_test.enabled', true);

        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->operationalClaims();
        $this->persistOperationalCalendarAccount($claims);
        $this->fakeOperationalUserValidator(['valid-admin-tool-id-token' => $claims]);

        $response = $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/security/operational-token-test', [
                'credential_id' => $credential['credential_id'],
                'client_secret' => $credential['secret'],
                'source_system' => 'calendar_global',
                'user_assertion' => [
                    'provider' => 'microsoft_entra',
                    'token_type' => 'id_token',
                    'token' => 'valid-admin-tool-id-token',
                ],
                'assertion_username' => 'leader@example.test',
            ])
            ->assertOk()
            ->assertJsonPath('data.auth_mode', 'trusted_application_user')
            ->assertJsonPath('data.consumer.source_system', 'home_office')
            ->assertJsonPath('data.validated', true)
            ->assertJsonPath('data.assertion_username', 'leader@example.test')
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'ttl_seconds']]);

        $plainToken = (string) $response->json('data.token');
        $this->assertNotSame('', $plainToken);
        $this->assertGreaterThan(0, (int) $response->json('data.ttl_seconds'));

        $encodedAudit = json_encode(DB::table('audit_logs')->get()->all(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($credential['secret'], $encodedAudit);
        $this->assertStringNotContainsString('valid-admin-tool-id-token', $encodedAudit);
        $this->assertStringNotContainsString($plainToken, $encodedAudit);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_operational_token_test_issued',
            'status' => 'success',
        ]);
    }

    public function test_admin_operational_token_tool_infers_source_system_from_credential(): void
    {
        config()->set('admin.auth.operational_token_test.enabled', true);

        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->operationalClaims();
        $this->persistOperationalCalendarAccount($claims);
        $this->fakeOperationalUserValidator(['valid-admin-tool-id-token' => $claims]);

        $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/security/operational-token-test', [
                'credential_id' => $credential['credential_id'],
                'client_secret' => $credential['secret'],
                'user_assertion' => [
                    'provider' => 'microsoft_entra',
                    'token_type' => 'id_token',
                    'token' => 'valid-admin-tool-id-token',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.auth_mode', 'trusted_application_user')
            ->assertJsonPath('data.consumer.consumer_id', 'home_office')
            ->assertJsonPath('data.consumer.source_system', 'home_office')
            ->assertJsonPath('data.validated', true);
    }

    public function test_recover_account_requires_permission(): void
    {
        config()->set('admin.auth.bootstrap_roles', ['operations_viewer']);
        $accountId = $this->seedAccount();

        $this->withAdminSession($this->adminToken())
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

        $this->withAdminSession($this->adminToken())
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

        $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/events/'.$eventId.'/reprocess')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'admin.event_reprocess_not_available');
    }

    public function test_failed_job_can_be_acknowledged_and_removed_from_failure_indicators(): void
    {
        $accountId = $this->seedAccount();
        $acknowledgedJobId = $this->seedJob($accountId, 'failed');
        $activeFailedJobId = $this->seedJob($accountId, 'failed');
        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/jobs?status=failed')
            ->assertOk()
            ->assertJsonPath('data.summary.failed', 2)
            ->assertJsonPath('data.summary.acknowledged_failed', 0)
            ->assertJsonPath('data.summary.reprocessable', 2);

        $this->withAdminSession($token)
            ->postJson('/api/admin/jobs/'.$acknowledgedJobId.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.id', $acknowledgedJobId)
            ->assertJsonPath('data.status', 'failed');

        $payload = DB::table('sync_jobs')->where('id', $acknowledgedJobId)->value('payload');
        $payload = is_string($payload) ? json_decode($payload, true) : $payload;

        $this->assertIsArray($payload);
        $this->assertNotEmpty($payload['admin_acknowledgement']['acknowledged_at'] ?? null);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_sync_job_acknowledged',
            'entity_type' => 'sync_job',
            'entity_id' => $acknowledgedJobId,
            'status' => 'success',
        ]);

        $this->withAdminSession($token)
            ->getJson('/api/admin/jobs?status=failed')
            ->assertOk()
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.summary.acknowledged_failed', 1)
            ->assertJsonPath('data.summary.reprocessable', 1);

        $allFailedItems = $this->withAdminSession($token)
            ->getJson('/api/admin/jobs?status=failed')
            ->assertOk()
            ->json('data.items');

        $acknowledgedItem = collect($allFailedItems)->firstWhere('id', $acknowledgedJobId);
        $this->assertIsArray($acknowledgedItem);
        $this->assertNotEmpty($acknowledgedItem['acknowledged_at'] ?? null);

        $this->withAdminSession($token)
            ->getJson('/api/admin/jobs?status=failed&acknowledgement_status=unacknowledged')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $activeFailedJobId)
            ->assertJsonPath('data.items.0.acknowledged_at', null)
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.summary.acknowledged_failed', 0);

        $this->withAdminSession($token)
            ->getJson('/api/admin/jobs?status=failed&acknowledgement_status=acknowledged')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $acknowledgedJobId)
            ->assertJsonPath('data.summary.failed', 0)
            ->assertJsonPath('data.summary.acknowledged_failed', 1);

        $this->assertDatabaseHas('sync_jobs', [
            'id' => $activeFailedJobId,
            'status' => 'failed',
        ]);
    }

    public function test_event_rehydrate_creates_job_and_repair_publication_is_blocked(): void
    {
        Bus::fake();

        $accountId = $this->seedAccount();
        $eventId = $this->seedEvent($accountId);
        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->postJson('/api/admin/events/'.$eventId.'/rehydrate')
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'admin_event_rehydrate');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'admin_event_rehydrate',
            'status' => 'pending',
            'calendar_account_id' => $accountId,
        ]);

        $this->withAdminSession($token)
            ->postJson('/api/admin/events/'.$eventId.'/repair-publication')
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'blocked')
            ->assertJsonPath('data.error_code', 'ADMIN_REPAIR_PUBLICATION_UNSAFE');
    }

    public function test_admin_can_create_calendar_account_and_initial_full_sync(): void
    {
        Bus::fake();

        $this->withAdminSession($this->adminToken())
            ->postJson('/api/admin/calendar-accounts', [
                'owner_email' => 'new.outlook@example.test',
                'sync_enabled' => true,
                'panel_access_enabled' => false,
                'calendar_access_profile' => 'own_read_only',
                'panel_access_notes' => 'Cadastro inicial pelo painel.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.account.owner_email', 'new.outlook@example.test')
            ->assertJsonPath('data.initial_sync.operation', 'sync_full_account')
            ->assertJsonPath('data.initial_sync.status', 'pending');

        $accountId = (string) DB::table('calendar_accounts')->where('owner_email', 'new.outlook@example.test')->value('id');

        $this->assertNotSame('', $accountId);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'source_system' => 'calendar_platform',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_full_account',
            'status' => 'pending',
            'source_system' => 'admin_panel',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_calendar_account_created',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
        ]);
    }

    public function test_calendar_accounts_can_be_filtered_by_active_registration_status(): void
    {
        $activeAccountId = $this->seedAccount(ownerEmail: 'active.account@example.test');
        $inactiveAccountId = $this->seedAccount(ownerEmail: 'inactive.account@example.test');
        DB::table('calendar_accounts')->where('id', $inactiveAccountId)->update(['sync_enabled' => false]);
        $token = $this->adminToken();

        $activeIds = array_column(
            $this->withAdminSession($token)
                ->getJson('/api/admin/calendar-accounts?status=active')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $inactiveIds = array_column(
            $this->withAdminSession($token)
                ->getJson('/api/admin/calendar-accounts?status=inactive')
                ->assertOk()
                ->json('data.items'),
            'id',
        );

        $this->assertContains($activeAccountId, $activeIds);
        $this->assertNotContains($inactiveAccountId, $activeIds);
        $this->assertContains($inactiveAccountId, $inactiveIds);
        $this->assertNotContains($activeAccountId, $inactiveIds);
    }

    public function test_dashboard_and_sync_status_ignore_historical_failed_jobs_after_new_success(): void
    {
        $accountId = $this->seedAccount(ownerEmail: 'recovered@example.test');
        $this->seedJob($accountId, 'failed');

        DB::table('sync_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => 'completed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'processed_count' => 1,
            'failed_count' => 0,
            'payload' => json_encode(['calendar_account_id' => $accountId]),
            'created_at' => now()->addMinute(),
            'updated_at' => now()->addMinute(),
        ]);

        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.metrics.jobs_failed', 0);

        $this->withAdminSession($token)
            ->getJson('/api/admin/sync-status')
            ->assertOk()
            ->assertJsonPath('data.failed_jobs', 0)
            ->assertJsonCount(0, 'data.reprocessable_jobs');
    }

    public function test_dashboard_failed_jobs_indicator_ignores_jobs_without_account_context(): void
    {
        DB::table('sync_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => 'graph_event_update',
            'source_system' => 'calendar_global',
            'status' => 'failed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => null,
            'processed_count' => 0,
            'failed_count' => 1,
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Graph publication failed.',
            'payload' => json_encode(['event_id' => (string) Str::uuid()]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.metrics.jobs_failed', 0)
            ->assertJsonMissingPath('data.status_reasons.0');
    }

    public function test_dashboard_and_sync_status_ignore_failed_jobs_for_sync_disabled_accounts(): void
    {
        $accountId = $this->seedAccount(ownerEmail: 'disabled-sync@example.test');
        $this->seedJob($accountId, 'failed');
        DB::table('calendar_accounts')->where('id', $accountId)->update(['sync_enabled' => false]);

        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.metrics.jobs_failed', 0)
            ->assertJsonMissingPath('data.status_reasons.0');

        $this->withAdminSession($token)
            ->getJson('/api/admin/sync-status')
            ->assertOk()
            ->assertJsonPath('data.failed_jobs', 0)
            ->assertJsonCount(0, 'data.reprocessable_jobs');
    }

    private function adminToken(): string
    {
        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }

    /**
     * @return array{credential_id: string, secret: string}
     */
    private function persistConsumerWithCredential(string $consumerId): array
    {
        $consumerUuid = (string) Str::uuid();

        DB::table('api_consumers')->insert([
            'id' => $consumerUuid,
            'consumer_id' => $consumerId,
            'display_name' => str_replace('_', ' ', $consumerId),
            'entra_app_id' => $consumerId.'-app-id',
            'source_system' => $consumerId,
            'enabled' => true,
            'allow_all_accounts' => true,
            'description' => null,
            'disabled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['events.read', 'events.write'] as $scope) {
            DB::table('api_consumer_scopes')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerUuid,
                'scope' => $scope,
                'created_at' => now(),
            ]);
        }

        foreach (['events.read', 'events.create', 'events.update', 'events.delete'] as $operation) {
            DB::table('api_consumer_operations')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerUuid,
                'operation' => $operation,
                'created_at' => now(),
            ]);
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

        return [
            'credential_id' => $credentialId,
            'secret' => $secret,
        ];
    }

    private function operationalClaims(): EntraUserClaims
    {
        return new EntraUserClaims(
            objectId: 'oid-leader',
            tenantId: 'tenant-id',
            email: 'leader@example.test',
            name: 'Leader Test',
            rawClaims: [
                'oid' => 'oid-leader',
                'tid' => 'tenant-id',
                'preferred_username' => 'leader@example.test',
                'name' => 'Leader Test',
            ],
        );
    }

    private function persistOperationalCalendarAccount(EntraUserClaims $claims): string
    {
        $profileId = DB::table('admin_calendar_access_profiles')->where('code', 'own_write_team_sector_write')->value('id');
        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'microsoft_graph',
            'owner_email' => $claims->email,
            'display_name' => $claims->name,
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'team_code' => 'team-a',
            'sector_code' => 'sector-a',
            'sync_enabled' => true,
            'panel_access_enabled' => false,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => $profileId,
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $accountId;
    }

    /**
     * @param  array<string, EntraUserClaims|EntraJwtValidationException>  $tokens
     */
    private function fakeOperationalUserValidator(array $tokens): void
    {
        $this->app->instance(AppEntraUserTokenValidator::class, new class($tokens) extends AppEntraUserTokenValidator
        {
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

                throw new EntraJwtValidationException(
                    'app_user_jwt_invalid_signature',
                    'APP_AUTH_USER_ASSERTION_INVALID',
                    'invalid',
                );
            }
        });
    }

    private function seedAccount(string $ownerEmail = 'ops-account@example.test', ?string $teamCode = 'team-a', ?string $sectorCode = 'sector-support'): string
    {
        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => $ownerEmail,
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'sync_enabled' => true,
            'team_code' => $teamCode,
            'team_name' => $teamCode !== null ? 'Equipe A' : null,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode !== null ? 'Setor Suporte' : null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $accountId;
    }

    private function seedEvent(string $accountId, string $ownerEmail = 'ops-account@example.test', ?string $teamCode = 'team-a', ?string $sectorCode = 'sector-support'): string
    {
        $eventId = (string) Str::uuid();

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $teamCode,
            'team_name' => 'Equipe A',
            'sector_code' => $sectorCode,
            'sector_name' => 'Setor Suporte',
            'organization_resolution_status' => 'resolved',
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

    public function test_integration_errors_can_be_filtered_by_resolution_status(): void
    {
        $accountId = $this->seedAccount();
        $openErrorId = $this->seedIntegrationError($accountId);
        $resolvedErrorId = $this->seedIntegrationError($accountId);

        DB::table('integration_errors')->where('id', $resolvedErrorId)->update(['resolved_at' => now()]);

        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/integration-errors?status=open')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $openErrorId)
            ->assertJsonPath('data.items.0.related_account.owner_email', 'ops-account@example.test');

        $this->withAdminSession($token)
            ->postJson('/api/admin/integration-errors/'.$openErrorId.'/resolve')
            ->assertOk()
            ->assertJsonPath('data.id', $openErrorId);

        $this->assertNotNull(DB::table('integration_errors')->where('id', $openErrorId)->value('resolved_at'));
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'admin_integration_error_mark_seen',
            'entity_type' => 'integration_error',
            'entity_id' => $openErrorId,
            'status' => 'success',
        ]);

        $this->withAdminSession($token)
            ->getJson('/api/admin/integration-errors?status=resolved')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);
    }

    public function test_integration_errors_include_related_account_for_event_entity(): void
    {
        $accountId = $this->seedAccount(ownerEmail: 'event-owner@example.test');
        $eventId = $this->seedEvent($accountId, ownerEmail: 'event-owner@example.test');

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_event_update',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Graph failed',
            'payload' => json_encode(['event_id' => $eventId]),
            'retryable' => false,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withAdminSession($this->adminToken())
            ->getJson('/api/admin/integration-errors?entity_type=calendar_event')
            ->assertOk()
            ->assertJsonPath('data.items.0.entity_id', $eventId)
            ->assertJsonPath('data.items.0.related_account.owner_email', 'event-owner@example.test');
    }

    public function test_audit_logs_can_be_filtered_by_duration_measurement(): void
    {
        $accountId = $this->seedAccount();
        $notMeasuredId = $this->seedAuditLog($accountId);
        $measuredId = $this->seedAuditLog($accountId);

        DB::table('audit_logs')->where('id', $measuredId)->update(['duration_ms' => 245]);

        $token = $this->adminToken();

        $this->withAdminSession($token)
            ->getJson('/api/admin/audit-logs?duration_status=measured&entity_id='.$accountId)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $measuredId)
            ->assertJsonPath('data.items.0.duration_ms', 245);

        $this->withAdminSession($token)
            ->getJson('/api/admin/audit-logs?duration_status=not_measured&entity_id='.$accountId)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $notMeasuredId)
            ->assertJsonPath('data.items.0.duration_ms', null);
    }

    private function seedIntegrationError(string $accountId): string
    {
        $id = (string) Str::uuid();

        DB::table('integration_errors')->insert([
            'id' => $id,
            'provider' => 'microsoft_graph',
            'operation_type' => 'sync_incremental_account',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_ERROR',
            'error_message' => 'Graph failed',
            'payload' => json_encode(['calendar_account_id' => $accountId]),
            'retryable' => true,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function seedAuditLog(string $accountId): string
    {
        $id = (string) Str::uuid();

        DB::table('audit_logs')->insert([
            'id' => $id,
            'request_id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'source_system' => 'calendar_global',
            'operation_type' => 'sync_incremental_account',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
            'provider' => 'microsoft_graph',
            'status' => 'failed',
            'metadata' => json_encode(['calendar_account_id' => $accountId]),
            'created_at' => now(),
        ]);

        return $id;
    }

    private function seedAccountAndJob(string $status): string
    {
        $accountId = $this->seedAccount();

        return $this->seedJob($accountId, $status);
    }

    private function tokenForScopedUser(string $email, string $profile): string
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

        return (string) $this->postJson('/api/admin/auth/entra-login', [
            'access_token' => $email,
        ])->json('data.token');
    }
}
