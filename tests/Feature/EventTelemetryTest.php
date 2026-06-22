<?php

namespace Tests\Feature;

use App\Application\Contracts\GraphEventProviderInterface;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class EventTelemetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_telemetry_for_published_event_returns_event_publication_diagnostics_and_event_link(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-published');
        $this->markLatestJob($event['id'], [
            'status' => 'completed',
            'finished_at' => now(),
            'processed_count' => 1,
            'failed_count' => 0,
        ]);
        $this->linkEventToGraph($event['id'], 'graph-telemetry-published', 'linked');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.event.id', $event['id'])
            ->assertJsonPath('data.event.source_system', 'calendar_global')
            ->assertJsonPath('data.publication.status', 'linked')
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.event_link.provider_event_id', 'graph-telemetry-published')
            ->assertJsonPath('data.summary.has_active_graph_link', true)
            ->assertJsonPath('data.summary.recommended_action', 'none');
    }

    public function test_telemetry_for_pending_job_returns_pending_operation(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-pending');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'pending')
            ->assertJsonPath('data.summary.has_pending_operation', true)
            ->assertJsonPath('data.summary.recommended_action', 'wait_for_worker')
            ->assertJsonPath('data.sync_jobs.0.job_type', 'graph_calendar_global_create');
    }

    public function test_telemetry_for_failed_job_returns_sanitized_error(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-failed');
        $this->markLatestJob($event['id'], [
            'status' => 'failed',
            'finished_at' => now(),
            'failed_count' => 1,
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => 'Authorization: Bearer secret-token X-Request-Signature=secret-signature client_secret=super-secret',
            'payload' => json_encode([
                'event_id' => $event['id'],
                'authorization' => 'Bearer secret-token',
                'x_request_signature' => 'secret-signature',
                'client_secret' => 'super-secret',
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->insertIntegrationError($event['id']);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry?include_payload=1');

        $response
            ->assertOk()
            ->assertJsonPath('data.summary.has_failed_operation', true)
            ->assertJsonPath('data.summary.recommended_action', 'reprocess_failed_job')
            ->assertJsonPath('data.sync_jobs.0.error_code', 'GRAPH_PERMANENT_ERROR')
            ->assertJsonPath('data.sync_jobs.0.payload.authorization', '[REDACTED]')
            ->assertJsonPath('data.sync_jobs.0.payload.x_request_signature', '[REDACTED]')
            ->assertJsonPath('data.sync_jobs.0.payload.client_secret', '[REDACTED]');

        $encoded = json_encode($response->json('data'), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret-token', $encoded);
        $this->assertStringNotContainsString('secret-signature', $encoded);
        $this->assertStringNotContainsString('super-secret', $encoded);
        $this->assertStringContainsString('[REDACTED]', $encoded);
    }

    public function test_telemetry_accepts_true_false_query_boolean_strings(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-boolean-strings');
        $this->insertIntegrationError($event['id']);
        $this->insertAuditLog($event['id'], now());

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry?limit=20&include_payload=true&include_audit=false&include_errors=true');

        $response
            ->assertOk()
            ->assertJsonPath('data.sync_jobs.0.payload.event_id', $event['id'])
            ->assertJsonCount(1, 'data.integration_errors')
            ->assertJsonCount(0, 'data.audit_logs');
    }

    public function test_telemetry_can_read_soft_deleted_calendar_global_event(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-soft-deleted');
        $this->linkEventToGraph($event['id'], 'graph-telemetry-deleted', 'deleted');

        DB::table('calendar_events')->where('id', $event['id'])->update([
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertOk()
            ->assertJsonPath('data.event.id', $event['id'])
            ->assertJsonPath('data.publication_diagnostics.state', 'deleted')
            ->assertJsonPath('data.summary.recommended_action', 'event_already_deleted');
    }

    public function test_telemetry_does_not_call_microsoft_graph(): void
    {
        Http::fake();
        $this->app->instance(GraphEventProviderInterface::class, new ThrowingGraphEventProvider());
        $event = $this->createCalendarGlobalEvent('telemetry-no-graph');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_telemetry_can_read_imported_microsoft_graph_event_with_graph_link(): void
    {
        $event = $this->createImportedMicrosoftGraphEvent();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertOk()
            ->assertJsonPath('data.event.id', $event['id'])
            ->assertJsonPath('data.event.source_system', 'microsoft_graph')
            ->assertJsonPath('data.publication.status', 'linked')
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.event_link.provider_event_id', $event['provider_event_id'])
            ->assertJsonPath('data.summary.has_active_graph_link', true);
    }

    public function test_telemetry_requires_sync_read_scope_and_hides_events_outside_consumer_scope(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-auth');

        $this
            ->withHeaders($this->limitedCalendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertForbidden();

        $this
            ->withHeaders($this->homeOfficeHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry')
            ->assertNotFound();
    }

    public function test_telemetry_timeline_is_descending_and_limit_applies_to_jobs_errors_and_audit_logs(): void
    {
        $event = $this->createCalendarGlobalEvent('telemetry-limit');
        $this->insertRelatedJob($event, 'graph_calendar_global_update', 'failed', now()->subMinutes(3));
        $this->insertRelatedJob($event, 'graph_calendar_global_delete', 'failed', now()->subMinute());
        $this->insertIntegrationError($event['id'], now()->subMinutes(2));
        $this->insertIntegrationError($event['id'], now()->subMinute());
        $this->insertAuditLog($event['id'], now()->subMinutes(2));
        $this->insertAuditLog($event['id'], now()->subMinute());

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'].'/telemetry?limit=1');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.sync_jobs')
            ->assertJsonCount(1, 'data.integration_errors')
            ->assertJsonCount(1, 'data.audit_logs');

        $timestamps = array_column($response->json('data.timeline'), 'timestamp');
        $sorted = $timestamps;
        rsort($sorted);
        $this->assertSame($sorted, $timestamps);
    }

    public function test_telemetry_returns_404_for_missing_or_non_calendar_global_event(): void
    {
        $missingEventId = (string) Str::uuid();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$missingEventId.'/telemetry')
            ->assertNotFound();

        $homeOffice = $this->createHomeOfficeEvent();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$homeOffice['id'].'/telemetry')
            ->assertNotFound();
    }

    /**
     * @return array{id: string, calendar_account_id: string}
     */
    private function createCalendarGlobalEvent(string $key): array
    {
        Queue::fake();
        $this->createCalendarAccount('telemetry.owner@example.test', 'calendar_global');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', [
                'owner_email' => 'telemetry.owner@example.test',
                'event_type' => 'personal_event',
                'title' => 'Telemetry event',
                'starts_at' => '2026-04-08T10:00:00-03:00',
                'ends_at' => '2026-04-08T11:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
                'is_all_day' => false,
                'external_reference' => $key.':'.(string) Str::uuid(),
                'idempotency_key' => $key.'-'.(string) Str::uuid(),
            ]);

        $response->assertCreated();

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    /**
     * @return array{id: string}
     */
    private function createHomeOfficeEvent(): array
    {
        Queue::fake();
        $this->createCalendarAccount('home.telemetry@example.test', 'home_office');

        $response = $this
            ->withHeaders($this->homeOfficeHeaders())
            ->postJson('/api/events', [
                'owner_email' => 'home.telemetry@example.test',
                'event_type' => 'home_office',
                'title' => 'Home office telemetry no leak',
                'starts_at' => '2026-04-08T09:00:00-03:00',
                'ends_at' => '2026-04-08T18:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
                'is_all_day' => false,
                'external_reference' => 'home-telemetry:'.(string) Str::uuid(),
                'idempotency_key' => 'home-telemetry-'.(string) Str::uuid(),
            ]);

        $response->assertCreated();

        return ['id' => $response->json('data.id')];
    }

    private function createCalendarAccount(string $ownerEmail, string $sourceSystem): void
    {
        $ownerEmail = mb_strtolower($ownerEmail);

        if (DB::table('calendar_accounts')->where('owner_email', $ownerEmail)->exists()) {
            return;
        }

        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => $sourceSystem,
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => 'team-telemetry',
            'team_name' => 'Team Telemetry',
            'sector_code' => 'sector-telemetry',
            'sector_name' => 'Sector Telemetry',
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

    /**
     * @return array{id: string, provider_event_id: string}
     */
    private function createImportedMicrosoftGraphEvent(): array
    {
        $accountId = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $providerEventId = 'graph-imported-'.(string) Str::uuid();
        $now = now();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'imported.telemetry@example.test',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'imported.telemetry@example.test',
            'provider_calendar_id' => null,
            'team_code' => 'team-imported',
            'team_name' => 'Equipe Importada',
            'sector_code' => null,
            'sector_name' => null,
            'leader_email' => null,
            'external_identifiers' => null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_user_groups',
            'organization_resolved_at' => $now,
            'sync_enabled' => true,
            'last_synced_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'owner_email' => 'imported.telemetry@example.test',
            'team_code' => 'team-imported',
            'team_name' => 'Equipe Importada',
            'sector_code' => null,
            'sector_name' => null,
            'leader_email' => null,
            'organization_resolution_status' => 'resolved',
            'event_type' => 'personal_event',
            'authority' => 'external_source',
            'source_system' => 'microsoft_graph',
            'title' => 'Imported Graph telemetry event',
            'description' => null,
            'description_format' => 'text',
            'starts_at' => '2026-04-09T10:00:00-03:00',
            'ends_at' => '2026-04-09T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'status' => 'active',
            'idempotency_key' => null,
            'external_reference' => $providerEventId,
            'metadata' => json_encode(['provider' => 'microsoft_graph'], JSON_THROW_ON_ERROR),
            'location' => null,
            'locations' => null,
            'attendees' => null,
            'response_requested' => false,
            'allow_new_time_proposals' => true,
            'hide_attendees' => false,
            'importance' => 'normal',
            'sensitivity' => 'normal',
            'show_as' => 'busy',
            'is_online_meeting' => false,
            'online_meeting_provider' => 'unknown',
            'online_meeting' => null,
            'recurrence' => null,
            'response_status' => null,
            'organizer' => null,
            'is_organizer' => false,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        $this->linkEventToGraph($eventId, $providerEventId, 'linked');

        return [
            'id' => $eventId,
            'provider_event_id' => $providerEventId,
        ];
    }

    private function linkEventToGraph(string $eventId, string $providerEventId, string $status): void
    {
        DB::table('event_links')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => $providerEventId,
            'link_status' => $status,
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function markLatestJob(string $eventId, array $attributes): void
    {
        $jobId = DB::table('sync_jobs')
            ->where('payload->event_id', $eventId)
            ->latest('created_at')
            ->value('id');

        $this->assertIsString($jobId);

        DB::table('sync_jobs')
            ->where('id', $jobId)
            ->update($attributes + ['updated_at' => now()]);
    }

    /**
     * @param  array{id: string, calendar_account_id: string}  $event
     */
    private function insertRelatedJob(array $event, string $jobType, string $status, mixed $createdAt): void
    {
        DB::table('sync_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => $jobType,
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $event['calendar_account_id'],
            'started_at' => $status === 'failed' ? $createdAt : null,
            'finished_at' => $status === 'failed' ? $createdAt : null,
            'processed_count' => 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'error_code' => $status === 'failed' ? 'GRAPH_PERMANENT_ERROR' : null,
            'error_message' => $status === 'failed' ? 'Graph failed.' : null,
            'payload' => json_encode(['event_id' => $event['id'], 'calendar_account_id' => $event['calendar_account_id']], JSON_THROW_ON_ERROR),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function insertIntegrationError(string $eventId, mixed $occurredAt = null): void
    {
        $occurredAt ??= now();

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_calendar_global_create',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => 'Graph failed Authorization: Bearer secret-token',
            'payload' => json_encode(['event_id' => $eventId, 'token' => 'secret-token'], JSON_THROW_ON_ERROR),
            'retryable' => false,
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);
    }

    private function insertAuditLog(string $eventId, mixed $createdAt): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'request_id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'source_system' => 'calendar_global',
            'operation_type' => 'graph_calendar_global_create',
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'provider' => 'microsoft_graph',
            'status' => 'completed',
            'duration_ms' => 10,
            'error_code' => null,
            'error_message' => null,
            'metadata' => json_encode(['event_id' => $eventId, 'authorization' => 'Bearer secret-token'], JSON_THROW_ON_ERROR),
            'created_at' => $createdAt,
        ]);
    }
}

final class ThrowingGraphEventProvider implements GraphEventProviderInterface
{
    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse
    {
        throw new RuntimeException('Graph should not be called by event telemetry.');
    }

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse
    {
        throw new RuntimeException('Graph should not be called by event telemetry.');
    }

    public function deleteEvent(GraphDeleteEventRequest $request): void
    {
        throw new RuntimeException('Graph should not be called by event telemetry.');
    }

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse
    {
        throw new RuntimeException('Graph should not be called by event telemetry.');
    }

    public function listEventsByRange(GraphListEventsRequest $request): array
    {
        throw new RuntimeException('Graph should not be called by event telemetry.');
    }

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse
    {
        throw new RuntimeException('Graph should not be called by event telemetry.');
    }
}
