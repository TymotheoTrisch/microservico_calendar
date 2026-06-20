<?php

namespace Tests\Feature;

use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Services\CalendarAccountGraphSyncExecutionService;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Integrations\MicrosoftGraph\Exceptions\GraphRateLimitException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CalendarAccountGraphSyncExecutionBoundariesTest extends TestCase
{
    use RefreshDatabase;

    private BoundaryGraphEventProvider $graphProvider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->graphProvider = new BoundaryGraphEventProvider();
        $this->app->instance(GraphEventProviderInterface::class, $this->graphProvider);
    }

    public function test_full_sync_returns_without_graph_call_when_account_lock_is_not_acquired(): void
    {
        $accountId = $this->seedAccount('locked-sync@example.test');
        $syncJobId = $this->seedSyncJob($accountId, 'sync_full_account', 'pending');
        $lock = Cache::lock('sync:graph:sync_full_account:'.$accountId, 60);

        $this->assertTrue($lock->get());

        try {
            app(CalendarAccountGraphSyncExecutionService::class)
                ->executeFull($accountId, $syncJobId, 'calendar_global');
        } finally {
            $lock->release();
        }

        $this->assertSame(0, $this->graphProvider->deltaCalls);
        $this->assertSame(0, $this->graphProvider->rangeCalls);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJobId,
            'status' => 'pending',
            'processed_count' => 0,
        ]);
        $this->assertDatabaseMissing('sync_checkpoints', ['calendar_account_id' => $accountId]);
        $this->assertDatabaseMissing('calendar_events', ['calendar_account_id' => $accountId]);
    }

    public function test_completed_full_sync_job_returns_without_graph_call_or_duplicate_import(): void
    {
        $accountId = $this->seedAccount('completed-sync@example.test');
        $syncJobId = $this->seedSyncJob($accountId, 'sync_full_account', 'completed');

        app(CalendarAccountGraphSyncExecutionService::class)
            ->executeFull($accountId, $syncJobId, 'calendar_global');

        $this->assertSame(0, $this->graphProvider->deltaCalls);
        $this->assertSame(0, $this->graphProvider->rangeCalls);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJobId,
            'status' => 'completed',
            'processed_count' => 1,
        ]);
        $this->assertDatabaseMissing('sync_checkpoints', ['calendar_account_id' => $accountId]);
        $this->assertDatabaseMissing('calendar_events', ['calendar_account_id' => $accountId]);
        $this->assertDatabaseMissing('event_links', ['provider' => 'microsoft_graph']);
    }

    public function test_incremental_sync_failure_after_partial_page_keeps_partial_checkpoint_and_does_not_complete_job(): void
    {
        $accountId = $this->seedAccount('partial-failure@example.test');
        $syncJobId = $this->seedSyncJob($accountId, 'sync_incremental_account', 'pending');
        $this->graphProvider->deltaResponses = [
            new GraphDeltaEventsResponse(
                items: [$this->graphEvent('graph-partial-before-failure', 'Imported before failure')],
                nextToken: 'partial-next-token',
                deltaToken: null,
                rawItemCount: 1,
                hydrationGetCount: 0,
            ),
            new GraphRateLimitException(
                message: 'Internal Graph rate limit reached for the current minute window.',
                retryAfterSeconds: 60,
            ),
        ];

        try {
            app(CalendarAccountGraphSyncExecutionService::class)
                ->executeIncremental($accountId, $syncJobId, 'calendar_global');

            $this->fail('Expected GraphRateLimitException.');
        } catch (GraphRateLimitException $exception) {
            $this->assertSame('GRAPH_RATE_LIMITED', $exception->errorCode);
        }

        $this->assertSame(2, $this->graphProvider->deltaCalls);
        $this->assertDatabaseHas('sync_checkpoints', [
            'calendar_account_id' => $accountId,
            'checkpoint_token' => 'partial-next-token',
        ]);
        $metadata = $this->jsonColumn('sync_checkpoints', 'metadata', ['calendar_account_id' => $accountId]);
        $this->assertTrue($metadata['partial']);
        $this->assertSame(1, $metadata['pages_processed']);

        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJobId,
            'status' => 'processing',
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'id' => $syncJobId,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('event_links', [
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-partial-before-failure',
            'link_status' => 'linked',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'sync_incremental_account',
            'entity_id' => $accountId,
            'status' => 'failed',
            'error_code' => 'GRAPH_RATE_LIMITED',
        ]);
    }

    private function seedAccount(string $ownerEmail): string
    {
        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => 'team-boundary',
            'team_name' => 'Team Boundary',
            'sector_code' => 'sector-boundary',
            'sector_name' => 'Sector Boundary',
            'leader_email' => 'leader@example.test',
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'organization_resolved_at' => now(),
            'sync_enabled' => true,
            'requires_resync' => false,
            'checkpoint_status' => 'valid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $accountId;
    }

    private function seedSyncJob(string $accountId, string $jobType, string $status): string
    {
        $syncJobId = (string) Str::uuid();

        DB::table('sync_jobs')->insert([
            'id' => $syncJobId,
            'job_type' => $jobType,
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
            'started_at' => $status === 'processing' ? now() : null,
            'finished_at' => in_array($status, ['completed', 'failed'], true) ? now() : null,
            'processed_count' => $status === 'completed' ? 1 : 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'payload' => json_encode(['calendar_account_id' => $accountId], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $syncJobId;
    }

    private function graphEvent(string $providerEventId, string $subject): GraphEventResponse
    {
        return new GraphEventResponse(
            providerEventId: $providerEventId,
            subject: $subject,
            startsAt: '2026-04-08T10:00:00-03:00',
            endsAt: '2026-04-08T11:00:00-03:00',
            timezone: 'E. South America Standard Time',
            isAllDay: false,
            showAs: 'busy',
        );
    }

    /**
     * @param  array<string, mixed>  $where
     * @return array<string, mixed>
     */
    private function jsonColumn(string $table, string $column, array $where): array
    {
        $query = DB::table($table);

        foreach ($where as $field => $value) {
            $query->where($field, $value);
        }

        $payload = $query->value($column);

        $this->assertIsString($payload);

        return json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }
}

final class BoundaryGraphEventProvider implements GraphEventProviderInterface
{
    public int $deltaCalls = 0;

    public int $rangeCalls = 0;

    /** @var array<int, GraphDeltaEventsResponse|GraphRateLimitException> */
    public array $deltaResponses = [];

    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse
    {
        throw new \LogicException('Graph create should not be called by these tests.');
    }

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse
    {
        throw new \LogicException('Graph update should not be called by these tests.');
    }

    public function deleteEvent(GraphDeleteEventRequest $request): void
    {
        throw new \LogicException('Graph delete should not be called by these tests.');
    }

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse
    {
        throw new \LogicException('Graph get should not be called by these tests.');
    }

    public function listEventsByRange(GraphListEventsRequest $request): array
    {
        $this->rangeCalls++;

        throw new \LogicException('Graph range should not be called by these tests.');
    }

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse
    {
        $this->deltaCalls++;
        $response = array_shift($this->deltaResponses);

        if ($response instanceof GraphRateLimitException) {
            throw $response;
        }

        return $response ?? new GraphDeltaEventsResponse(
            items: [],
            nextToken: null,
            deltaToken: 'delta-token',
        );
    }
}
