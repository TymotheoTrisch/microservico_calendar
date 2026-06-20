<?php

namespace Tests\Feature;

use App\Application\Admin\Queries\AdminReconciliationRelatedRecordsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminReconciliationRelatedRecordsQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_latest_jobs_by_event_id_ignores_superseded_jobs(): void
    {
        $eventId = (string) Str::uuid();
        $olderJobId = $this->seedSyncJob($eventId, 'failed', now()->subMinutes(10));
        $latestActiveJobId = $this->seedSyncJob($eventId, 'completed', now()->subMinutes(2));
        $supersededJobId = $this->seedSyncJob($eventId, 'superseded', now());

        $jobs = app(AdminReconciliationRelatedRecordsQuery::class)->latestJobsByEventId([$eventId]);

        $this->assertArrayHasKey($eventId, $jobs);
        $this->assertSame($latestActiveJobId, (string) $jobs[$eventId]->getAttribute('id'));
        $this->assertNotSame($olderJobId, (string) $jobs[$eventId]->getAttribute('id'));
        $this->assertNotSame($supersededJobId, (string) $jobs[$eventId]->getAttribute('id'));
    }

    public function test_latest_jobs_by_event_id_supports_calendar_event_id_payload_key(): void
    {
        $eventId = (string) Str::uuid();
        $jobId = $this->seedSyncJob($eventId, 'failed', now(), 'calendar_event_id');

        $jobs = app(AdminReconciliationRelatedRecordsQuery::class)->latestJobsByEventId([$eventId]);

        $this->assertArrayHasKey($eventId, $jobs);
        $this->assertSame($jobId, (string) $jobs[$eventId]->getAttribute('id'));
    }

    public function test_latest_jobs_by_event_id_returns_empty_for_unrelated_event(): void
    {
        $this->assertSame(
            [],
            app(AdminReconciliationRelatedRecordsQuery::class)->latestJobsByEventId([(string) Str::uuid()]),
        );
    }

    private function seedSyncJob(string $eventId, string $status, mixed $createdAt, string $payloadKey = 'event_id'): string
    {
        $jobId = (string) Str::uuid();

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => 'graph_calendar_global_update',
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'processed_count' => 0,
            'failed_count' => 0,
            'payload' => json_encode([$payloadKey => $eventId], JSON_THROW_ON_ERROR),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $jobId;
    }
}
