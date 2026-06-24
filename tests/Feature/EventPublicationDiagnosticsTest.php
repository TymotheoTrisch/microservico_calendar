<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventPublicationDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_with_active_event_link_returns_linked_or_updated_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-linked', 'linked');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.graph_link_status', 'linked')
            ->assertJsonPath('data.publication_diagnostics.provider_event_id', 'graph-linked');
    }

    public function test_event_with_pending_job_returns_pending_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'pending')
            ->assertJsonPath('data.publication_diagnostics.graph_link_status', 'missing')
            ->assertJsonPath('data.publication_diagnostics.last_job_status', 'pending')
            ->assertJsonPath('data.publication_diagnostics.sync_history_count', 1);
    }

    public function test_event_with_processing_job_returns_processing_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->updateLatestJob($event['id'], ['status' => 'processing', 'started_at' => now()]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'processing')
            ->assertJsonPath('data.publication_diagnostics.last_job_status', 'processing');
    }

    public function test_event_with_permanent_failed_job_returns_failed_diagnostics_and_sanitized_error(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->updateLatestJob($event['id'], [
            'status' => 'failed',
            'finished_at' => now(),
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => 'TimeZoneNotSupportedException Authorization: Bearer secret-token X-Request-Signature=secret-signature',
        ]);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'failed')
            ->assertJsonPath('data.publication_diagnostics.error_code', 'GRAPH_PERMANENT_ERROR')
            ->assertJsonPath('data.publication_diagnostics.retryable', false);

        $message = (string) $response->json('data.publication_diagnostics.error_message');
        $this->assertStringContainsString('TimeZoneNotSupportedException', $message);
        $this->assertStringContainsString('Bearer [REDACTED]', $message);
        $this->assertStringNotContainsString('secret-token', $message);
        $this->assertStringNotContainsString('secret-signature', $message);
    }

    public function test_event_with_retryable_failed_job_returns_retrying_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $jobId = $this->updateLatestJob($event['id'], [
            'status' => 'failed',
            'finished_at' => now(),
            'error_code' => 'GRAPH_RATE_LIMITED',
            'error_message' => 'Internal Graph rate limit reached.',
        ]);
        $this->insertIntegrationError($event['id'], 'graph_event_create', 'GRAPH_RATE_LIMITED', true);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'retrying')
            ->assertJsonPath('data.publication_diagnostics.last_job_id', $jobId)
            ->assertJsonPath('data.publication_diagnostics.retry_count', 1)
            ->assertJsonPath('data.publication_diagnostics.retryable', true);
    }

    public function test_event_with_deleted_link_returns_deleted_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-deleted', 'deleted');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'deleted')
            ->assertJsonPath('data.publication_diagnostics.graph_link_status', 'deleted');
    }

    public function test_calendar_global_event_without_link_or_job_returns_orphan_not_applicable_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();
        DB::table('sync_jobs')->where('payload->event_id', $event['id'])->delete();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'not_applicable')
            ->assertJsonPath('data.publication_diagnostics.flags.0', 'orphan')
            ->assertJsonPath('data.publication_diagnostics.sync_history_count', 0);
    }

    public function test_completed_job_without_link_returns_inconsistent_diagnostics(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->updateLatestJob($event['id'], ['status' => 'completed', 'finished_at' => now()]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'inconsistent')
            ->assertJsonPath('data.publication_diagnostics.flags.0', 'completed_job_without_graph_link');
    }

    public function test_events_list_returns_diagnostics_and_calendar_view_stays_display_only_without_graph_calls(): void
    {
        Http::fake();
        $event = $this->createCalendarGlobalEvent();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication_diagnostics.state', 'pending');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonMissingPath('data.items.0.publication')
            ->assertJsonMissingPath('data.items.0.publication_diagnostics');

        Http::assertNothingSent();
    }

    /**
     * @return array{id: string, calendar_account_id: string}
     */
    private function createCalendarGlobalEvent(): array
    {
        Queue::fake();
        $this->createCalendarAccount('diagnostics.owner@example.test');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', [
                'owner_email' => 'diagnostics.owner@example.test',
                'title' => 'Diagnostics event',
                'starts_at' => '2026-04-08T10:00:00-03:00',
                'ends_at' => '2026-04-08T11:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
                'is_all_day' => false,
                'external_reference' => 'diagnostics:'.(string) Str::uuid(),
                'idempotency_key' => 'diagnostics-'.(string) Str::uuid(),
            ]);

        $response->assertCreated();

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    private function createCalendarAccount(string $ownerEmail): void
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
            'team_code' => 'team-diagnostics',
            'team_name' => 'Team Diagnostics',
            'sector_code' => 'sector-diagnostics',
            'sector_name' => 'Sector Diagnostics',
            'leader_email' => null,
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

    private function linkEventToGraph(string $eventId, string $providerEventId, string $linkStatus): void
    {
        DB::table('event_links')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => $providerEventId,
            'link_status' => $linkStatus,
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function updateLatestJob(string $eventId, array $attributes): string
    {
        $jobId = (string) DB::table('sync_jobs')
            ->where('payload->event_id', $eventId)
            ->latest('created_at')
            ->value('id');

        $this->assertNotSame('', $jobId);
        DB::table('sync_jobs')->where('id', $jobId)->update($attributes + ['updated_at' => now()]);

        return $jobId;
    }

    private function insertIntegrationError(string $eventId, string $operationType, string $errorCode, bool $retryable): void
    {
        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => $operationType,
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'calendar_global',
            'error_code' => $errorCode,
            'error_message' => 'Retryable Graph error.',
            'payload' => json_encode(['event_id' => $eventId], JSON_THROW_ON_ERROR),
            'retryable' => $retryable,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
