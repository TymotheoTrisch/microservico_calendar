<?php

namespace Tests\Feature;

use App\Application\Services\SyncAdministrationService;
use App\Support\Utils\OperationalDateTimeFormatter;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.timezone', 'America/Sao_Paulo');
        date_default_timezone_set('America/Sao_Paulo');
        config()->set('admin.auth.enabled', true);
        config()->set('admin.auth.bootstrap_email', 'admin@local');
        config()->set('admin.auth.bootstrap_name', 'Calendar Admin');
        config()->set('admin.auth.bootstrap_password_hash', Hash::make('secret-admin-password'));
        config()->set('admin.auth.token_secret', 'admin-test-token-secret');
        config()->set('admin.auth.bootstrap_roles', ['platform_admin']);
    }

    public function test_operational_formatter_returns_utc_z(): void
    {
        $formatter = app(OperationalDateTimeFormatter::class);
        config()->set('database.connections.pgsql.timezone', 'America/Sao_Paulo');

        $this->assertNull($formatter->format(null));
        $this->assertSame(
            '2026-05-13T03:15:00Z',
            $formatter->format(new DateTimeImmutable('2026-05-13T00:15:00-03:00')),
        );
        $this->assertSame(
            '2026-05-13T03:15:00Z',
            $formatter->format(new DateTimeImmutable('2026-05-13 03:15:00', new DateTimeZone('UTC'))),
        );
        $this->assertSame(
            '2026-05-13T10:15:00Z',
            $formatter->format('2026-05-13 07:15:00'),
        );
    }

    public function test_admin_operational_timestamps_are_serialized_as_utc_z(): void
    {
        $accountId = (string) Str::uuid();
        $jobId = (string) Str::uuid();
        $instant = new DateTimeImmutable('2026-05-13T03:15:00Z');

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'timezone.ops@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'timezone.ops@example.test',
            'sync_enabled' => true,
            'created_at' => $instant,
            'updated_at' => $instant,
        ]);

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => 'completed',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'started_at' => $instant,
            'finished_at' => $instant,
            'processed_count' => 1,
            'failed_count' => 0,
            'created_at' => $instant,
            'updated_at' => $instant,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->getJson('/api/admin/jobs/'.$jobId)
            ->assertOk();

        foreach (['created_at', 'updated_at', 'started_at', 'finished_at'] as $field) {
            $value = $response->json("data.job.{$field}");
            $this->assertIsString($value);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value);
            $this->assertStringNotContainsString('-03:00', $value);
        }
    }

    public function test_admin_health_exposes_server_time_utc_and_display_timezone(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->getJson('/api/admin/health')
            ->assertOk()
            ->assertJsonPath('data.application_timezone', 'America/Sao_Paulo')
            ->assertJsonPath('data.display_timezone', 'America/Sao_Paulo')
            ->assertJson(fn ($json) => $json->whereType('data.server_time_utc', 'string')->etc());
    }

    public function test_recover_stale_detection_compares_real_utc_instants(): void
    {
        config()->set('services.sync.stale_job_seconds', 300);

        $accountId = (string) Str::uuid();
        $staleJobId = (string) Str::uuid();
        $freshJobId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'stale.utc@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'stale.utc@example.test',
            'sync_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sync_jobs')->insert([
            [
                'id' => $staleJobId,
                'job_type' => 'sync_full_account',
                'source_system' => 'calendar_global',
                'status' => 'processing',
                'provider' => 'microsoft_graph',
                'calendar_account_id' => $accountId,
                'started_at' => now()->subHours(4),
                'processed_count' => 0,
                'failed_count' => 0,
                'created_at' => now()->subHours(4),
                'updated_at' => now()->subHours(4),
            ],
            [
                'id' => $freshJobId,
                'job_type' => 'sync_incremental_account',
                'source_system' => 'calendar_global',
                'status' => 'processing',
                'provider' => 'microsoft_graph',
                'calendar_account_id' => $accountId,
                'started_at' => now()->subMinute(),
                'processed_count' => 0,
                'failed_count' => 0,
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
        ]);

        $result = app(SyncAdministrationService::class)->recoverAccountSync($accountId, 'calendar_global', clearRateLimit: false);

        $this->assertSame([$staleJobId], $result->failedSyncJobIds);
        $this->assertSame(1, $result->activeSyncJobsRemaining);
        $this->assertDatabaseHas('sync_jobs', ['id' => $staleJobId, 'status' => 'failed']);
        $this->assertDatabaseHas('sync_jobs', ['id' => $freshJobId, 'status' => 'processing']);
    }

    private function adminToken(): string
    {
        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }
}
