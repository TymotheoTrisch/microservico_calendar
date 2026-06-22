<?php

namespace Tests\Feature;

use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Services\CalendarAccountGraphSyncExecutionService;
use App\Application\Services\SyncAdministrationService;
use App\Integrations\MicrosoftGraph\Clients\GraphExceptionClassifier;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Integrations\MicrosoftGraph\Exceptions\GraphDeltaTokenExpiredException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class GraphDeltaTokenExpiredSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_classifier_maps_sync_state_not_found_410_to_delta_token_expired(): void
    {
        $classified = app(GraphExceptionClassifier::class)->classify(
            new RuntimeException('410 Gone SyncStateNotFound The sync state generation is not found for $deltatoken.', 410),
        );

        $this->assertInstanceOf(GraphDeltaTokenExpiredException::class, $classified);
        $this->assertSame('GRAPH_DELTA_TOKEN_EXPIRED', $classified->errorCode);
        $this->assertFalse($classified->retryable);
    }

    public function test_incremental_sync_invalidates_expired_checkpoint_and_marks_account_for_resync(): void
    {
        $accountId = $this->seedAccount();
        $syncJobId = $this->seedSyncJob($accountId, 'sync_incremental_account', 'pending');
        $this->seedCheckpoint($accountId, 'expired-token');
        $this->app->instance(GraphEventProviderInterface::class, new ExpiredDeltaTokenGraphProvider('expired-token'));

        try {
            app(CalendarAccountGraphSyncExecutionService::class)->executeIncremental($accountId, $syncJobId, 'calendar_global');
            $this->fail('Expected expired delta token exception.');
        } catch (GraphDeltaTokenExpiredException $exception) {
            $this->assertSame('GRAPH_DELTA_TOKEN_EXPIRED', $exception->errorCode);
        }

        $checkpoint = DB::table('sync_checkpoints')->where('calendar_account_id', $accountId)->first();
        $this->assertNotNull($checkpoint);
        $this->assertNull($checkpoint->checkpoint_token);

        $metadata = json_decode((string) $checkpoint->metadata, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('expired', $metadata['checkpoint_status']);
        $this->assertSame('GRAPH_DELTA_TOKEN_EXPIRED', $metadata['invalidated_reason']);
        $this->assertTrue($metadata['has_checkpoint']);

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'requires_resync' => true,
            'checkpoint_status' => 'expired',
            'last_sync_error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'sync_incremental_account',
            'entity_type' => 'calendar_account',
            'entity_id' => $accountId,
            'status' => 'failed',
            'error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
        ]);
    }

    public function test_expired_checkpoint_incremental_request_queues_full_sync_instead(): void
    {
        Bus::fake();
        $accountId = $this->seedAccount(requiresResync: true, checkpointStatus: 'expired');

        $accepted = app(SyncAdministrationService::class)->requestIncrementalSync($accountId, 'calendar_global');

        $this->assertSame('sync_full_account', $accepted->operation);
        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_full_account',
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_incremental_account',
            'status' => 'pending',
        ]);
    }

    public function test_reset_checkpoint_incremental_request_queues_full_sync_instead(): void
    {
        Bus::fake();
        $accountId = $this->seedAccount(requiresResync: true, checkpointStatus: 'reset');

        $accepted = app(SyncAdministrationService::class)->requestIncrementalSync($accountId, 'calendar_global');

        $this->assertSame('sync_full_account', $accepted->operation);
        $this->assertDatabaseHas('sync_jobs', [
            'calendar_account_id' => $accountId,
            'job_type' => 'sync_full_account',
            'status' => 'pending',
        ]);
    }

    public function test_reprocess_of_expired_incremental_job_is_blocked(): void
    {
        Bus::fake();
        $accountId = $this->seedAccount();
        $syncJobId = $this->seedSyncJob(
            $accountId,
            'sync_incremental_account',
            'failed',
            errorCode: 'GRAPH_DELTA_TOKEN_EXPIRED',
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Expired delta checkpoint jobs must be recovered with a full account sync');

        app(SyncAdministrationService::class)->requestReprocess($syncJobId, 'calendar_global');
    }

    public function test_obsolete_failed_job_command_supersedes_old_expired_delta_failures_without_deleting_history(): void
    {
        $accountId = $this->seedAccount();
        $this->seedCheckpoint($accountId, 'legacy-expired-token');
        $oldJobId = $this->seedSyncJob(
            $accountId,
            'sync_incremental_account',
            'failed',
            errorCode: 'GRAPH_PERMANENT_ERROR',
            errorMessage: '410 Gone SyncStateNotFound $deltatoken failed',
            createdAt: now()->subDays(2),
        );
        $latestJobId = $this->seedSyncJob(
            $accountId,
            'sync_incremental_account',
            'failed',
            errorCode: 'GRAPH_PERMANENT_ERROR',
            errorMessage: '410 Gone SyncStateNotFound $deltatoken failed',
            createdAt: now()->subDay(),
        );

        Artisan::call('sync:classify-obsolete-failed-jobs', ['--apply' => true]);
        $output = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(2, $output['expired_delta_failed_jobs']);
        $this->assertSame(1, $output['accounts_requiring_resync']);
        $this->assertSame(1, $output['checkpoints_invalidated']);
        $this->assertSame(1, $output['obsolete_jobs_marked_superseded']);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $oldJobId,
            'status' => 'superseded',
            'error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $latestJobId,
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'requires_resync' => true,
            'checkpoint_status' => 'expired',
            'last_sync_error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
        ]);
        $this->assertNull(DB::table('sync_checkpoints')->where('calendar_account_id', $accountId)->value('checkpoint_token'));
    }

    public function test_obsolete_failed_job_command_can_disable_invalid_graph_accounts(): void
    {
        $accountId = $this->seedAccount();
        $oldJobId = $this->seedSyncJob(
            $accountId,
            'sync_incremental_account',
            'failed',
            errorCode: 'GRAPH_PERMANENT_ERROR',
            errorMessage: '404 Not Found {"error":{"code":"ErrorInvalidUser","message":"The requested user is invalid."}}',
            createdAt: now()->subDays(2),
        );
        $latestJobId = $this->seedSyncJob(
            $accountId,
            'sync_incremental_account',
            'failed',
            errorCode: 'GRAPH_PERMANENT_ERROR',
            errorMessage: '404 Not Found {"error":{"code":"ErrorInvalidUser","message":"The requested user is invalid."}}',
            createdAt: now()->subDay(),
        );

        Artisan::call('sync:classify-obsolete-failed-jobs', [
            '--apply' => true,
            '--disable-invalid-accounts' => true,
        ]);
        $output = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(2, $output['invalid_graph_account_failed_jobs']);
        $this->assertSame(1, $output['invalid_graph_accounts']);
        $this->assertSame(1, $output['invalid_graph_obsolete_jobs_marked_superseded']);
        $this->assertSame(1, $output['invalid_graph_accounts_sync_disabled']);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $oldJobId,
            'status' => 'superseded',
            'error_code' => 'GRAPH_INVALID_ACCOUNT',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $latestJobId,
            'status' => 'failed',
            'error_code' => 'GRAPH_PERMANENT_ERROR',
        ]);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'sync_enabled' => false,
            'checkpoint_status' => 'invalid_account',
            'last_sync_error_code' => 'GRAPH_INVALID_ACCOUNT',
        ]);
    }

    private function seedAccount(bool $requiresResync = false, string $checkpointStatus = 'valid'): string
    {
        $accountId = (string) Str::uuid();
        $now = now();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'delta-expired@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'delta-expired@example.test',
            'sync_enabled' => true,
            'team_code' => 'team-delta',
            'team_name' => 'Equipe Delta',
            'sector_code' => 'sector-delta',
            'sector_name' => 'Setor Delta',
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'requires_resync' => $requiresResync,
            'checkpoint_status' => $checkpointStatus,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $accountId;
    }

    private function seedCheckpoint(string $accountId, string $token): void
    {
        DB::table('sync_checkpoints')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'checkpoint_key' => 'calendar_account:'.$accountId,
            'calendar_account_id' => $accountId,
            'checkpoint_token' => $token,
            'synced_at' => now()->subDay(),
            'metadata' => json_encode(['checkpoint_status' => 'valid'], JSON_THROW_ON_ERROR),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
    }

    private function seedSyncJob(
        string $accountId,
        string $jobType,
        string $status,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        mixed $createdAt = null,
    ): string {
        $jobId = (string) Str::uuid();
        $createdAt ??= now();

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => $jobType,
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'started_at' => $status === 'processing' ? $createdAt : null,
            'finished_at' => in_array($status, ['failed', 'completed'], true) ? $createdAt : null,
            'processed_count' => $status === 'completed' ? 1 : 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'payload' => json_encode(['calendar_account_id' => $accountId], JSON_THROW_ON_ERROR),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $jobId;
    }
}

final class ExpiredDeltaTokenGraphProvider implements GraphEventProviderInterface
{
    public function __construct(private readonly string $expectedCheckpointToken)
    {
    }

    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse
    {
        throw new \LogicException('Not used by this test.');
    }

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse
    {
        throw new \LogicException('Not used by this test.');
    }

    public function deleteEvent(GraphDeleteEventRequest $request): void
    {
        throw new \LogicException('Not used by this test.');
    }

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse
    {
        throw new \LogicException('Not used by this test.');
    }

    public function listEventsByRange(GraphListEventsRequest $request): array
    {
        throw new \LogicException('Not used by this test.');
    }

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse
    {
        if ($request->checkpointToken !== $this->expectedCheckpointToken) {
            throw new \LogicException('Incremental sync reused an unexpected checkpoint token.');
        }

        throw new GraphDeltaTokenExpiredException(
            message: '410 Gone SyncStateNotFound The sync state generation is not found for $deltatoken.',
        );
    }
}
