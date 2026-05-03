<?php

namespace Tests\Feature;

use App\Application\Services\GraphEventSyncFailureService;
use App\Application\Services\HomeOfficeGraphSyncFailureService;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GraphEventSyncFailureServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_graph_event_sync_failure_service_records_calendar_global_failure(): void
    {
        $syncJobId = $this->createPendingSyncJob('graph_calendar_global_create', 'calendar_global');
        $eventId = (string) Str::uuid();

        app(GraphEventSyncFailureService::class)->recordFailure(
            syncJobId: $syncJobId,
            eventId: $eventId,
            sourceSystem: 'calendar_global',
            operationType: 'graph_calendar_global_create',
            throwable: new GraphPermanentException(
                message: 'Graph rejected the event payload.',
                errorCode: 'GRAPH_INVALID_EVENT',
                statusCode: 400,
            ),
        );

        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJobId,
            'status' => 'failed',
            'failed_count' => 1,
            'error_code' => 'GRAPH_INVALID_EVENT',
            'error_message' => 'Graph rejected the event payload.',
        ]);

        $this->assertDatabaseHas('integration_errors', [
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_calendar_global_create',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_INVALID_EVENT',
            'error_message' => 'Graph rejected the event payload.',
            'retryable' => false,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'source_system' => 'calendar_global',
            'operation_type' => 'graph_calendar_global_create',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'provider' => 'microsoft_graph',
            'status' => 'failed',
            'error_code' => 'GRAPH_INVALID_EVENT',
            'error_message' => 'Graph rejected the event payload.',
        ]);

        $integrationError = DB::table('integration_errors')->where('entity_id', $eventId)->first();
        $this->assertSame(['sync_job_id' => $syncJobId], $this->decodeJsonColumn($integrationError->payload));

        $auditLog = DB::table('audit_logs')->where('entity_id', $eventId)->first();
        $this->assertSame(['sync_job_id' => $syncJobId], $this->decodeJsonColumn($auditLog->metadata));
    }

    public function test_home_office_failure_service_delegates_to_generic_graph_event_failure_service(): void
    {
        $syncJobId = $this->createPendingSyncJob('graph_home_office_create', 'home_office');
        $eventId = (string) Str::uuid();

        app(HomeOfficeGraphSyncFailureService::class)->recordFailure(
            syncJobId: $syncJobId,
            eventId: $eventId,
            sourceSystem: 'home_office',
            operationType: 'graph_home_office_create',
            throwable: new GraphPermanentException(
                message: 'Graph rejected the home office event.',
                errorCode: 'GRAPH_HOME_OFFICE_INVALID_EVENT',
                statusCode: 400,
            ),
        );

        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJobId,
            'status' => 'failed',
            'error_code' => 'GRAPH_HOME_OFFICE_INVALID_EVENT',
            'error_message' => 'Graph rejected the home office event.',
        ]);

        $this->assertDatabaseHas('integration_errors', [
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_home_office_create',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'home_office',
            'error_code' => 'GRAPH_HOME_OFFICE_INVALID_EVENT',
            'error_message' => 'Graph rejected the home office event.',
            'retryable' => false,
        ]);
    }

    public function test_calendar_global_graph_jobs_depend_on_generic_failure_service(): void
    {
        $jobFiles = glob(app_path('Jobs/Dispatch*CalendarGlobalGraphEventJob.php'));

        $this->assertNotEmpty($jobFiles);

        foreach ($jobFiles as $jobFile) {
            $contents = file_get_contents($jobFile);

            $this->assertIsString($contents);
            $this->assertStringNotContainsString('HomeOfficeGraphSyncFailureService', $contents, $jobFile);
            $this->assertStringContainsString('GraphEventSyncFailureService', $contents, $jobFile);
        }
    }

    private function createPendingSyncJob(string $jobType, string $sourceSystem): string
    {
        $syncJobId = (string) Str::uuid();

        DB::table('sync_jobs')->insert([
            'id' => $syncJobId,
            'job_type' => $jobType,
            'source_system' => $sourceSystem,
            'status' => 'pending',
            'provider' => 'microsoft_graph',
            'payload' => json_encode(['event_id' => (string) Str::uuid()]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $syncJobId;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonColumn(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return json_decode((string) $value, true, flags: JSON_THROW_ON_ERROR);
    }
}
