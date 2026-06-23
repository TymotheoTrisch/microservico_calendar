<?php

namespace Tests\Feature;

use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Services\CalendarGlobalGraphSyncOperationService;
use App\Application\Services\GraphEventSyncFailureService;
use App\Jobs\DispatchCancelCalendarGlobalGraphEventJob;
use App\Jobs\DispatchCreateCalendarGlobalGraphEventJob;
use App\Jobs\DispatchDeleteCalendarGlobalGraphEventJob;
use App\Jobs\DispatchForwardCalendarGlobalGraphEventJob;
use App\Jobs\DispatchRangeSyncForCalendarAccountJob;
use App\Jobs\DispatchRespondCalendarGlobalGraphEventJob;
use App\Jobs\DispatchUpdateCalendarGlobalGraphEventJob;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CalendarGlobalCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_global_can_create_event_and_project_read_model_and_sync_job(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'idempotency_key' => 'calendar-global-create-characterization',
                'recurrence' => $this->weeklyRecurrence(),
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.source_system', 'calendar_global')
            ->assertJsonPath('data.title', 'Calendar Global planning')
            ->assertJsonPath('data.show_as', 'busy')
            ->assertJsonPath('data.is_online_meeting', true)
            ->assertJsonPath('data.attendees.0.email', 'required@example.test')
            ->assertJsonPath('data.locations.0.display_name', 'Room 10')
            ->assertJsonPath('data.recurrence.pattern.type', 'weekly')
            ->assertJsonPath('data.recurrence.range.type', 'end_date')
            ->assertJsonPath('data.publication.provider', 'microsoft_graph')
            ->assertJsonPath('data.publication.status', 'pending')
            ->assertJsonPath('data.publication.job_type', 'graph_calendar_global_create');
        $this->assertStringNotContainsString('event_type', json_encode($response->json(), JSON_THROW_ON_ERROR));

        $eventId = $response->json('data.id');
        $accountId = $response->json('data.calendar_account_id');

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'owner_email' => 'owner@example.test',
        ]);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'calendar_account_id' => $accountId,
            'authority' => 'external_source',
            'source_system' => 'calendar_global',
            'title' => 'Calendar Global planning',
            'show_as' => 'busy',
            'is_online_meeting' => true,
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $eventId,
            'calendar_account_id' => $accountId,
            'authority' => 'external_source',
            'source_system' => 'calendar_global',
            'title' => 'Calendar Global planning',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_create',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $accountId,
        ]);
        $this->assertDatabaseCount('event_links', 0);

        Queue::assertPushed(DispatchCreateCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_can_create_weekly_recurring_event(): void
    {
        Queue::fake();

        $recurrence = $this->weeklyRecurrence();
        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'idempotency_key' => 'calendar-global-weekly-recurrence',
                'recurrence' => $recurrence,
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.recurrence.pattern.type', 'weekly')
            ->assertJsonPath('data.recurrence.pattern.interval', 1)
            ->assertJsonPath('data.recurrence.pattern.days_of_week.0', 'wednesday')
            ->assertJsonPath('data.recurrence.range.type', 'end_date')
            ->assertJsonPath('data.recurrence.range.start_date', '2026-04-08')
            ->assertJsonPath('data.recurrence.range.end_date', '2026-04-29');

        $eventId = $response->json('data.id');
        $this->assertSame($recurrence, $this->storedRecurrence('calendar_events', 'id', $eventId));
        $this->assertSame($recurrence, $this->storedRecurrence('calendar_event_read_models', 'calendar_event_id', $eventId));
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_create',
            'source_system' => 'calendar_global',
            'status' => 'pending',
        ]);

        Queue::assertPushed(DispatchCreateCalendarGlobalGraphEventJob::class);
    }

    #[DataProvider('legacyEventTypeProvider')]
    public function test_calendar_global_rejects_legacy_event_type(string $eventType): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'idempotency_key' => 'calendar-global-legacy-type-rejected-'.$eventType,
                'event_type' => $eventType,
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['event_type']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('legacyEventTypeProvider')]
    public function test_calendar_global_rejects_legacy_event_type_on_update(string $eventType): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'title' => 'Legacy type update rejected',
                'event_type' => $eventType,
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['event_type']]);

        $this->assertDatabaseMissing('calendar_events', [
            'id' => $event['id'],
            'title' => 'Legacy type update rejected',
        ]);
    }

    public function test_calendar_global_rejects_invalid_iana_timezone_before_graph_job(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'timezone' => 'America/Sao Paulo',
                'idempotency_key' => 'calendar-global-invalid-timezone',
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['timezone']]);

        $this->assertSame(
            'The timezone field must be a valid IANA timezone identifier.',
            $response->json('details.timezone.0'),
        );
        $this->assertDatabaseCount('calendar_events', 0);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_create',
        ]);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_rejects_inverted_date_range_before_graph_job(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'starts_at' => '2026-04-08T11:30:00-03:00',
                'ends_at' => '2026-04-08T10:00:00-03:00',
                'idempotency_key' => 'calendar-global-inverted-range',
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['details' => ['ends_at']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_rejects_inconsistent_all_day_payload_before_graph_job(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'starts_at' => '2026-04-08T10:00:00-03:00',
                'ends_at' => '2026-04-09T00:00:00-03:00',
                'is_all_day' => true,
                'idempotency_key' => 'calendar-global-invalid-all-day',
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['details' => ['is_all_day']])
            ->assertJsonPath(
                'details.is_all_day.0',
                'All-day events must start and end at midnight in the event timezone.',
            );

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_rejects_invalid_attendees_and_graph_enums_before_graph_job(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'attendees' => [
                    ['email' => 'invalid-email', 'type' => 'required'],
                ],
                'online_meeting_provider' => 'zoom',
                'show_as' => 'very_busy',
                'importance' => 'critical',
                'sensitivity' => 'secret',
                'idempotency_key' => 'calendar-global-invalid-complex-input',
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure([
                'details' => [
                    'attendees.0.email',
                    'online_meeting_provider',
                    'show_as',
                    'importance',
                    'sensitivity',
                ],
            ]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_update_rejects_invalid_timezone_and_range_before_graph_job(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'starts_at' => '2026-04-08T12:00:00-03:00',
                'ends_at' => '2026-04-08T11:00:00-03:00',
                'timezone' => 'America/Sao Paulo',
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['details' => ['timezone']]);

        $rangeResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'starts_at' => '2026-04-08T12:00:00-03:00',
                'ends_at' => '2026-04-08T11:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
            ]);

        $rangeResponse
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['details' => ['ends_at']]);

        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'payload->event_id' => $event['id'],
        ]);
    }

    public function test_calendar_global_can_create_daily_recurring_event(): void
    {
        Queue::fake();

        $recurrence = [
            'pattern' => [
                'type' => 'daily',
                'interval' => 1,
            ],
            'range' => [
                'type' => 'no_end',
                'start_date' => '2026-04-08',
            ],
        ];

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'idempotency_key' => 'calendar-global-daily-recurrence',
                'recurrence' => $recurrence,
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.recurrence.pattern.type', 'daily')
            ->assertJsonPath('data.recurrence.range.type', 'no_end');

        $eventId = $response->json('data.id');
        $this->assertSame($recurrence, $this->storedRecurrence('calendar_events', 'id', $eventId));
        $this->assertSame($recurrence, $this->storedRecurrence('calendar_event_read_models', 'calendar_event_id', $eventId));

        Queue::assertPushed(DispatchCreateCalendarGlobalGraphEventJob::class);
    }

    #[DataProvider('validRecurrencePatternTypeProvider')]
    public function test_calendar_global_accepts_only_canonical_snake_case_pattern_types(string $patternType): void
    {
        Queue::fake();

        $recurrence = $this->recurrenceForPatternType($patternType);
        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'idempotency_key' => 'calendar-global-pattern-'.$patternType,
                'recurrence' => $recurrence,
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.recurrence.pattern.type', $patternType);

        $eventId = $response->json('data.id');
        $this->assertSame($recurrence, $this->storedRecurrence('calendar_events', 'id', $eventId));
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_create',
            'source_system' => 'calendar_global',
            'status' => 'pending',
        ]);

        Queue::assertPushed(DispatchCreateCalendarGlobalGraphEventJob::class);
    }

    #[DataProvider('validRecurrenceRangeTypeProvider')]
    public function test_calendar_global_accepts_only_canonical_snake_case_range_types(string $rangeType): void
    {
        Queue::fake();

        $recurrence = $this->recurrenceForRangeType($rangeType);
        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'idempotency_key' => 'calendar-global-range-'.$rangeType,
                'recurrence' => $recurrence,
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.recurrence.range.type', $rangeType);

        $eventId = $response->json('data.id');
        $this->assertSame($recurrence, $this->storedRecurrence('calendar_events', 'id', $eventId));

        Queue::assertPushed(DispatchCreateCalendarGlobalGraphEventJob::class);
    }

    #[DataProvider('graphPatternAliasProvider')]
    public function test_calendar_global_rejects_graph_pattern_type_aliases(string $patternType): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'recurrence' => [
                    'pattern' => [
                        'type' => $patternType,
                        'interval' => 1,
                        'days_of_week' => ['wednesday'],
                        'day_of_month' => 8,
                        'month' => 4,
                        'index' => 'first',
                    ],
                    'range' => [
                        'type' => 'end_date',
                        'start_date' => '2026-04-08',
                        'end_date' => '2026-04-29',
                    ],
                ],
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['recurrence.pattern.type']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('graphRangeAliasProvider')]
    public function test_calendar_global_rejects_graph_range_type_aliases(string $rangeType): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'recurrence' => [
                    'pattern' => [
                        'type' => 'daily',
                        'interval' => 1,
                    ],
                    'range' => [
                        'type' => $rangeType,
                        'start_date' => '2026-04-08',
                        'end_date' => '2026-04-29',
                    ],
                ],
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['recurrence.range.type']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_can_update_event_and_preserve_existing_graph_link(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-update');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'title' => 'Calendar Global planning updated',
                'description' => '<p>Updated agenda</p>',
                'show_as' => 'tentative',
                'attendees' => [
                    ['email' => 'updated@example.test', 'name' => 'Updated', 'type' => 'required'],
                ],
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $event['id'])
            ->assertJsonPath('data.title', 'Calendar Global planning updated')
            ->assertJsonPath('data.show_as', 'tentative')
            ->assertJsonPath('data.publication.provider', 'microsoft_graph')
            ->assertJsonPath('data.publication.provider_event_id', 'graph-event-update')
            ->assertJsonPath('data.publication.status', 'linked');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Calendar Global planning updated',
            'show_as' => 'tentative',
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'title' => 'Calendar Global planning updated',
            'show_as' => 'tentative',
            'provider_event_id' => 'graph-event-update',
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-event-update',
            'link_status' => 'linked',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);

        Queue::assertPushed(DispatchUpdateCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_patch_for_home_office_event_is_blocked_by_resource_authorization(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventSource($event['id'], 'home_office');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'title' => 'Cross source update attempt',
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Calendar Global planning',
            'source_system' => 'home_office',
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'payload->event_id' => $event['id'],
        ]);
    }

    public function test_home_office_patch_for_calendar_global_event_is_blocked_by_resource_authorization(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-cross-source-patch');

        $response = $this
            ->withHeaders($this->homeOfficeHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'title' => 'Home Office update attempt',
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Calendar Global planning',
            'source_system' => 'calendar_global',
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'payload->event_id' => $event['id'],
        ]);
    }

    public function test_calendar_global_patch_without_graph_link_updates_local_event_and_queues_publication_create(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'title' => 'Should not be persisted',
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Should not be persisted');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Should not be persisted',
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'title' => 'Should not be persisted',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_create',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertPushed(DispatchCreateCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_patch_with_deleted_graph_link_does_not_update_local_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-deleted-patch', 'deleted');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'title' => 'Should not be persisted',
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonPath(
                'details.event_id.0',
                'Graph-backed events require an active Microsoft Graph event_link before PATCH. Check publication_diagnostics and repair or publish the event before updating it.',
            );

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Calendar Global planning',
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-deleted-patch',
            'link_status' => 'deleted',
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertNotPushed(DispatchUpdateCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_can_update_event_adding_recurrence(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-update-recurrence');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'recurrence' => $this->weeklyRecurrence(),
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.recurrence.pattern.type', 'weekly')
            ->assertJsonPath('data.recurrence.range.end_date', '2026-04-29');

        $this->assertSame($this->weeklyRecurrence(), $this->storedRecurrence('calendar_events', 'id', $event['id']));
        $this->assertSame($this->weeklyRecurrence(), $this->storedRecurrence('calendar_event_read_models', 'calendar_event_id', $event['id']));
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);

        Queue::assertPushed(DispatchUpdateCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_can_update_event_removing_recurrence(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent([
            'recurrence' => $this->weeklyRecurrence(),
        ]);
        $this->linkEventToGraph($event['id'], 'graph-event-update-remove-recurrence');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'recurrence' => null,
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.recurrence', null);

        $this->assertNull($this->storedRecurrence('calendar_events', 'id', $event['id']));
        $this->assertNull($this->storedRecurrence('calendar_event_read_models', 'calendar_event_id', $event['id']));
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_update',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);

        Queue::assertPushed(DispatchUpdateCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_rejects_invalid_recurrence_pattern_type(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'recurrence' => [
                    'pattern' => [
                        'type' => 'every_business_moon',
                        'interval' => 1,
                    ],
                    'range' => [
                        'type' => 'end_date',
                        'start_date' => '2026-04-08',
                        'end_date' => '2026-04-29',
                    ],
                ],
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['recurrence.pattern.type']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_rejects_recurrence_without_start_date(): void
    {
        Queue::fake();

        $recurrence = $this->weeklyRecurrence();
        unset($recurrence['range']['start_date']);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'recurrence' => $recurrence,
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['recurrence.range.start_date']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_rejects_numbered_recurrence_without_number_of_occurrences(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'recurrence' => [
                    'pattern' => [
                        'type' => 'daily',
                        'interval' => 1,
                    ],
                    'range' => [
                        'type' => 'numbered',
                        'start_date' => '2026-04-08',
                    ],
                ],
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['recurrence.range.number_of_occurrences']]);

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_rejects_recurrence_end_date_before_start_date(): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload([
                'recurrence' => [
                    'pattern' => [
                        'type' => 'weekly',
                        'interval' => 1,
                        'days_of_week' => ['wednesday'],
                    ],
                    'range' => [
                        'type' => 'end_date',
                        'start_date' => '2026-04-29',
                        'end_date' => '2026-04-08',
                    ],
                ],
            ]));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $details = $response->json('details');
        $this->assertSame(
            'The recurrence.range.end_date field must be on or after recurrence.range.start_date.',
            $details['recurrence.range.end_date'][0] ?? null,
        );

        $this->assertDatabaseCount('calendar_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_calendar_global_can_delete_event_and_preserve_graph_link_until_worker_runs(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-delete');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'graph_calendar_global_delete')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-event-delete',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-event-delete',
            'link_status' => 'linked',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);

        Queue::assertPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_delete_with_active_link_exposes_pending_publication_diagnostics(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-delete-diagnostics');

        $deleteResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $syncJobId = $deleteResponse->json('data.sync_job_id');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'pending')
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_delete')
            ->assertJsonPath('data.publication_diagnostics.operation_job_id', $syncJobId);
    }

    public function test_calendar_global_delete_job_success_soft_deletes_event_and_marks_graph_link_deleted(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-delete-success');

        $deleteResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id'])
            ->assertAccepted();

        $this->mock(GraphEventProviderInterface::class, function ($mock): void {
            $mock->shouldReceive('deleteEvent')->once();
        });

        app(CalendarGlobalGraphSyncOperationService::class)->executeDelete(
            eventId: $event['id'],
            syncJobId: $deleteResponse->json('data.sync_job_id'),
            sourceSystem: 'calendar_global',
        );

        $this->assertSoftDeleted('calendar_events', ['id' => $event['id']]);
        $this->assertNotNull(DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->value('deleted_at'));
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-event-delete-success',
            'link_status' => 'deleted',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $deleteResponse->json('data.sync_job_id'),
            'status' => 'completed',
        ]);
    }

    public function test_calendar_global_delete_job_graph_failure_keeps_event_queryable_with_failed_diagnostics(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-delete-failed');

        $deleteResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id'])
            ->assertAccepted();

        $this->mock(GraphEventProviderInterface::class, function ($mock): void {
            $mock
                ->shouldReceive('deleteEvent')
                ->once()
                ->andThrow(new GraphPermanentException(
                    message: 'Graph refused delete.',
                    errorCode: 'GRAPH_DELETE_FAILED',
                    statusCode: 409,
                ));
        });

        $job = new DispatchDeleteCalendarGlobalGraphEventJob(
            eventId: $event['id'],
            syncJobId: $deleteResponse->json('data.sync_job_id'),
            sourceSystem: 'calendar_global',
        );
        $job->handle(
            app(CalendarGlobalGraphSyncOperationService::class),
            app(GraphEventSyncFailureService::class),
        );

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'deleted_at' => null,
        ]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'failed')
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_delete')
            ->assertJsonPath('data.publication_diagnostics.operation_error_code', 'GRAPH_DELETE_FAILED');
    }

    public function test_calendar_global_delete_rejects_organizer_event_with_attendees_without_force_and_points_to_cancel(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-delete-blocked');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['event_id']])
            ->assertJsonPath(
                'details.event_id.0',
                'Organizer events with attendees should use POST /api/events/'.$event['id'].'/cancel for Outlook cancellation semantics, or resend DELETE with force_delete=true for direct deletion.',
            );

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertNotPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_delete_allows_organizer_event_with_attendees_when_force_delete_is_true(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-delete-forced');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id'].'?force_delete=true');

        $response
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_delete')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
            'payload->event_id' => $event['id'],
        ]);

        Queue::assertPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_delete_without_link_but_with_graph_history_is_blocked(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'details.event_id.0',
                'Event '.$event['id'].' has Microsoft Graph sync history but no event_link. Manual reconciliation is required before deleting this event.',
            );

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertNotPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_delete_with_deleted_link_allows_local_cleanup(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-delete-already-deleted', 'deleted');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id'])
            ->assertNoContent();

        $this->assertSoftDeleted('calendar_events', ['id' => $event['id']]);
        $this->assertNotNull(DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->value('deleted_at'));
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-event-delete-already-deleted',
            'link_status' => 'deleted',
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertNotPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_delete_without_link_and_without_graph_history_allows_local_only_cleanup(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], []);
        DB::table('sync_jobs')
            ->where(function ($query) use ($event): void {
                $query
                    ->where('payload->event_id', $event['id'])
                    ->orWhere('payload->calendar_event_id', $event['id']);
            })
            ->delete();

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id'])
            ->assertNoContent();

        $this->assertSoftDeleted('calendar_events', ['id' => $event['id']]);
        $this->assertNotNull(DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->value('deleted_at'));
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertNotPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_force_delete_does_not_skip_missing_link_safety(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id'].'?force_delete=true');

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'details.event_id.0',
                'Event '.$event['id'].' has Microsoft Graph sync history but no event_link. Manual reconciliation is required before deleting this event.',
            );

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        Queue::assertNotPushed(DispatchDeleteCalendarGlobalGraphEventJob::class);
    }

    public function test_home_office_delete_with_graph_history_without_link_is_blocked_like_generic_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventSource($event['id'], 'home_office');

        $response = $this
            ->withHeaders($this->homeOfficeHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $response
            ->assertUnprocessable()
            ->assertJsonPath(
                'details.event_id.0',
                'Event '.$event['id'].' has Microsoft Graph sync history but no event_link. Manual reconciliation is required before deleting this event.',
            );

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
    }

    public function test_calendar_global_delete_for_home_office_event_is_blocked_by_resource_authorization(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventSource($event['id'], 'home_office');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
    }

    public function test_home_office_delete_for_calendar_global_event_is_blocked_by_resource_authorization(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->homeOfficeHeaders())
            ->deleteJson('/api/events/'.$event['id'].'?force_delete=true');

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
    }

    public function test_calendar_global_delete_for_other_source_event_is_blocked_by_resource_authorization(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventSource($event['id'], 'other_system');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->deleteJson('/api/events/'.$event['id']);

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_delete',
            'payload->event_id' => $event['id'],
        ]);
    }

    public function test_calendar_global_can_get_event_detail_with_publication(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-detail');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $event['id'])
            ->assertJsonPath('data.source_system', 'calendar_global')
            ->assertJsonPath('data.publication.provider', 'microsoft_graph')
            ->assertJsonPath('data.publication.provider_event_id', 'graph-event-detail')
            ->assertJsonPath('data.publication.status', 'linked');
    }

    public function test_publication_diagnostics_link_active_without_pending_operation_keeps_link_state(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-linked');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.graph_link_status', 'linked')
            ->assertJsonPath('data.publication_diagnostics.operation_state', null)
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_create')
            ->assertJsonPath('data.publication_diagnostics.operation_job_status', 'completed');

        $this->assertNotContains('pending_operation', $response->json('data.publication_diagnostics.flags'));
        $this->assertNotContains('failed_operation', $response->json('data.publication_diagnostics.flags'));
    }

    public function test_publication_diagnostics_link_active_with_update_pending_exposes_pending_operation(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-update');
        $jobId = $this->insertGraphJobForEvent($event, 'graph_calendar_global_update', 'pending');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'pending')
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_update')
            ->assertJsonPath('data.publication_diagnostics.operation_job_id', $jobId)
            ->assertJsonPath('data.publication_diagnostics.operation_job_status', 'pending');

        $this->assertContains('pending_operation', $response->json('data.publication_diagnostics.flags'));
    }

    public function test_publication_diagnostics_link_active_with_respond_processing_exposes_processing_operation(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-respond');
        $jobId = $this->insertGraphJobForEvent($event, 'graph_calendar_global_respond', 'processing');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'processing')
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_respond')
            ->assertJsonPath('data.publication_diagnostics.operation_job_id', $jobId);

        $this->assertContains('processing_operation', $response->json('data.publication_diagnostics.flags'));
    }

    public function test_publication_diagnostics_link_active_with_cancel_failed_exposes_sanitized_failed_operation(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-cancel');
        $errorMessage = 'Graph failed. Authorization: Bearer secret-token X-Request-Signature=secret-signature';
        $jobId = $this->insertGraphJobForEvent(
            $event,
            'graph_calendar_global_cancel',
            'failed',
            'GRAPH_PERMANENT_ERROR',
            $errorMessage,
        );

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_calendar_global_cancel',
            'entity_type' => 'calendar_event',
            'entity_id' => $event['id'],
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => $errorMessage,
            'payload' => json_encode(['sync_job_id' => $jobId], JSON_THROW_ON_ERROR),
            'retryable' => false,
            'occurred_at' => now(),
            'resolved_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'failed')
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_cancel')
            ->assertJsonPath('data.publication_diagnostics.operation_error_code', 'GRAPH_PERMANENT_ERROR')
            ->assertJsonPath('data.publication_diagnostics.operation_retryable', false);

        $diagnostics = $response->json('data.publication_diagnostics');
        $this->assertSame($jobId, $diagnostics['operation_job_id']);
        $this->assertContains('failed_operation', $diagnostics['flags']);
        $this->assertStringContainsString('Graph failed', $diagnostics['operation_error_message']);
        $this->assertStringNotContainsString('secret-token', $diagnostics['operation_error_message']);
        $this->assertStringNotContainsString('secret-signature', $diagnostics['operation_error_message']);
    }

    public function test_publication_diagnostics_deleted_link_keeps_deleted_state_and_shows_delete_operation(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-deleted', 'deleted');
        $jobId = $this->insertGraphJobForEvent($event, 'graph_calendar_global_delete', 'pending');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'deleted')
            ->assertJsonPath('data.publication_diagnostics.graph_link_status', 'deleted')
            ->assertJsonPath('data.publication_diagnostics.operation_state', 'pending')
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_delete')
            ->assertJsonPath('data.publication_diagnostics.operation_job_id', $jobId);
    }

    public function test_publication_diagnostics_completed_job_does_not_look_pending(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-completed');
        $this->insertGraphJobForEvent($event, 'graph_calendar_global_update', 'completed');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.publication_diagnostics.operation_state', null)
            ->assertJsonPath('data.publication_diagnostics.operation_type', 'graph_calendar_global_update')
            ->assertJsonPath('data.publication_diagnostics.operation_job_status', 'completed');

        $this->assertNotContains('pending_operation', $response->json('data.publication_diagnostics.flags'));
        $this->assertNotContains('processing_operation', $response->json('data.publication_diagnostics.flags'));
    }

    public function test_publication_diagnostics_operation_fields_are_exposed_in_list_and_calendar_view(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->markLatestGraphJobCompleted($event['id'], 'graph_calendar_global_create');
        $this->linkEventToGraph($event['id'], 'graph-event-diagnostics-list');
        $this->insertGraphJobForEvent($event, 'graph_calendar_global_update', 'pending');

        $listResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?source_system=calendar_global&owner_email=owner@example.test');

        $listResponse
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.items.0.publication_diagnostics.operation_state', 'pending')
            ->assertJsonPath('data.items.0.publication_diagnostics.operation_type', 'graph_calendar_global_update');

        $viewResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&owner_email=owner@example.test');

        $viewResponse
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication_diagnostics.state', 'linked')
            ->assertJsonPath('data.items.0.publication_diagnostics.operation_state', 'pending')
            ->assertJsonPath('data.items.0.publication_diagnostics.operation_type', 'graph_calendar_global_update');
    }

    public function test_calendar_global_pending_graph_job_is_exposed_as_event_publication_status(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication.provider', 'microsoft_graph')
            ->assertJsonPath('data.publication.status', 'pending')
            ->assertJsonPath('data.publication.provider_event_id', null)
            ->assertJsonPath('data.publication.job_type', 'graph_calendar_global_create');

        $listResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?source_system=calendar_global&owner_email=owner@example.test');

        $listResponse
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication.status', 'pending');

        $viewResponse = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&owner_email=owner@example.test');

        $viewResponse
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication.status', 'pending');
    }

    public function test_calendar_global_failed_graph_job_without_link_is_exposed_as_event_publication_status(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $syncJobId = $this->latestSyncJobIdForEvent($event['id'], 'graph_calendar_global_create');
        $errorMessage = 'TimeZoneNotSupportedException: A valid TimeZone value must be specified. Authorization: Bearer secret-token X-Request-Signature=secret-signature';

        DB::table('sync_jobs')
            ->where('id', $syncJobId)
            ->update([
                'status' => 'failed',
                'finished_at' => now(),
                'error_code' => 'GRAPH_PERMANENT_ERROR',
                'error_message' => $errorMessage,
                'updated_at' => now(),
            ]);

        DB::table('integration_errors')->insert([
            'id' => (string) Str::uuid(),
            'provider' => 'microsoft_graph',
            'operation_type' => 'graph_calendar_global_create',
            'entity_type' => 'calendar_event',
            'entity_id' => $event['id'],
            'source_system' => 'calendar_global',
            'error_code' => 'GRAPH_PERMANENT_ERROR',
            'error_message' => $errorMessage,
            'payload' => json_encode(['sync_job_id' => $syncJobId], JSON_THROW_ON_ERROR),
            'retryable' => false,
            'occurred_at' => now(),
            'resolved_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication.provider', 'microsoft_graph')
            ->assertJsonPath('data.publication.status', 'failed')
            ->assertJsonPath('data.publication.job_id', $syncJobId)
            ->assertJsonPath('data.publication.job_type', 'graph_calendar_global_create')
            ->assertJsonPath('data.publication.error_code', 'GRAPH_PERMANENT_ERROR')
            ->assertJsonPath('data.publication.retryable', false);

        $publication = $response->json('data.publication');
        $this->assertStringContainsString('TimeZoneNotSupportedException', $publication['error_message']);
        $this->assertStringNotContainsString('secret-token', $publication['error_message']);
        $this->assertStringNotContainsString('secret-signature', $publication['error_message']);
    }

    public function test_calendar_global_deleted_event_link_is_exposed_as_deleted_publication_status(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-deleted-publication', 'deleted');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id']);

        $response
            ->assertOk()
            ->assertJsonPath('data.publication.provider', 'microsoft_graph')
            ->assertJsonPath('data.publication.provider_event_id', 'graph-event-deleted-publication')
            ->assertJsonPath('data.publication.status', 'deleted');
    }

    public function test_calendar_global_can_list_events_with_publication(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-list');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events?source_system=calendar_global&owner_email=owner@example.test');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication.provider_event_id', 'graph-event-list');
    }

    public function test_calendar_global_can_read_calendar_view_from_local_read_model(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-view');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/calendar-view?starts_at=2026-04-08T00:00:00-03:00&ends_at=2026-04-09T00:00:00-03:00&owner_email=owner@example.test');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $event['id'])
            ->assertJsonPath('data.items.0.publication.provider_event_id', 'graph-event-view');
    }

    public function test_calendar_global_can_request_rsvp_for_linked_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerRespondingAttendee($event['id'], 'OWNER@example.test');
        $this->linkEventToGraph($event['id'], 'graph-event-rsvp');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', [
                'owner_email' => 'owner@example.test',
                'action' => 'accept',
                'comment' => 'Accepted by characterization test.',
                'send_response' => true,
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'graph_calendar_global_respond')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_respond',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);
        $this->assertLatestActionJobPayload('graph_calendar_global_respond', $event['id'], [
            'provider_event_id' => 'graph-event-rsvp',
            'event_id' => $event['id'],
            'calendar_account_id' => $event['calendar_account_id'],
            'owner_email' => 'owner@example.test',
            'action' => 'accept',
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-event-rsvp',
            'link_status' => 'linked',
        ]);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'external_reference' => 'agenda-global:characterization',
        ]);

        Queue::assertPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_attendee_can_decline_linked_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerRespondingAttendee($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-decline');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', [
                'owner_email' => 'owner@example.test',
                'action' => 'decline',
                'comment' => 'Declined by characterization test.',
                'send_response' => false,
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_respond')
            ->assertJsonPath('data.status', 'pending');

        $this->assertLatestActionJobPayload('graph_calendar_global_respond', $event['id'], [
            'provider_event_id' => 'graph-event-decline',
            'event_id' => $event['id'],
            'calendar_account_id' => $event['calendar_account_id'],
            'owner_email' => 'owner@example.test',
            'action' => 'decline',
            'comment' => 'Declined by characterization test.',
            'send_response' => false,
        ]);
        Queue::assertPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_attendee_can_tentatively_accept_with_proposed_new_time(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerRespondingAttendee($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-tentative');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', [
                'owner_email' => 'owner@example.test',
                'action' => 'tentative',
                'comment' => 'Tentative with proposal.',
                'send_response' => true,
                'proposed_new_time' => [
                    'starts_at' => '2026-04-09T15:00:00-03:00',
                    'ends_at' => '2026-04-09T16:00:00-03:00',
                    'timezone' => 'America/Sao_Paulo',
                ],
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_respond');

        $this->assertLatestActionJobPayload('graph_calendar_global_respond', $event['id'], [
            'provider_event_id' => 'graph-event-tentative',
            'event_id' => $event['id'],
            'calendar_account_id' => $event['calendar_account_id'],
            'owner_email' => 'owner@example.test',
            'action' => 'tentative',
            'proposed_new_time' => [
                'starts_at' => '2026-04-09T15:00:00-03:00',
                'ends_at' => '2026-04-09T16:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
            ],
        ]);
        Queue::assertPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_organizer_cannot_respond_to_own_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], [
            ['email' => 'another.attendee@example.test', 'name' => 'Another', 'type' => 'required'],
        ]);
        $this->setEventGraphMetadata($event['id'], [
            'is_organizer' => true,
            'organizer' => ['email' => 'owner@example.test', 'name' => 'Owner'],
        ]);
        $this->linkEventToGraph($event['id'], 'graph-event-organizer-respond');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'The event organizer cannot respond to their own event.');

        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_respond',
            'payload->event_id' => $event['id'],
        ]);
        Queue::assertNotPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_event_without_attendees_rejects_respond(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventGraphMetadata($event['id'], $this->nonOrganizerGraphMetadata());
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-no-attendees-respond');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.attendees.0', 'The event must have attendees before it can be responded to.');

        Queue::assertNotPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_unrelated_mailbox_cannot_respond(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventGraphMetadata($event['id'], $this->nonOrganizerGraphMetadata());
        $this->linkEventToGraph($event['id'], 'graph-event-owner-not-attendee');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.owner_email.0', 'The calendar account owner is not a participant of this event.');

        Queue::assertNotPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_response_requested_false_rejects_respond(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], $this->ownerAttendees());
        $this->setEventGraphMetadata($event['id'], [
            ...$this->nonOrganizerGraphMetadata(),
            'response_requested' => false,
        ]);
        $this->linkEventToGraph($event['id'], 'graph-event-response-not-requested');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', ['action' => 'accept'])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'This event is not requesting attendee responses.');

        Queue::assertNotPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_proposed_new_time_rejected_when_not_allowed_by_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventAttendees($event['id'], $this->ownerAttendees());
        $this->setEventGraphMetadata($event['id'], [
            ...$this->nonOrganizerGraphMetadata(),
            'allow_new_time_proposals' => false,
        ]);
        $this->linkEventToGraph($event['id'], 'graph-event-no-proposal');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', [
                'action' => 'tentative',
                'proposed_new_time' => [
                    'starts_at' => '2026-04-09T15:00:00-03:00',
                    'ends_at' => '2026-04-09T16:00:00-03:00',
                    'timezone' => 'America/Sao_Paulo',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.proposed_new_time.0', 'Proposed new time is not allowed for this event.');

        Queue::assertNotPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_proposed_new_time_with_invalid_time_rejects_respond(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerRespondingAttendee($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-invalid-proposal');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', [
                'action' => 'tentative',
                'proposed_new_time' => [
                    'starts_at' => '2026-04-09T16:00:00-03:00',
                    'ends_at' => '2026-04-09T15:00:00-03:00',
                    'timezone' => 'America/Sao_Paulo',
                ],
            ])
            ->assertUnprocessable();

        $this->assertSame(
            'The proposed new time.ends at field must be a date after proposed new time.starts at.',
            $response->json('details')['proposed_new_time.ends_at'][0] ?? null,
        );

        Queue::assertNotPushed(DispatchRespondCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_can_request_cancel_for_organizer_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-cancel');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/cancel', [
                'owner_email' => 'owner@example.test',
                'comment' => 'Cancelled by characterization test.',
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'graph_calendar_global_cancel')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_cancel',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);
        $this->assertLatestActionJobPayload('graph_calendar_global_cancel', $event['id'], [
            'provider_event_id' => 'graph-event-cancel',
            'event_id' => $event['id'],
            'calendar_account_id' => $event['calendar_account_id'],
            'owner_email' => 'owner@example.test',
        ]);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'external_reference' => 'agenda-global:characterization',
        ]);

        Queue::assertPushed(DispatchCancelCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_can_request_forward_for_linked_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerForwardingOrganizer($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-forward');
        $storedAttendees = DB::table('calendar_events')->where('id', $event['id'])->value('attendees');
        $storedReadModelAttendees = DB::table('calendar_event_read_models')
            ->where('calendar_event_id', $event['id'])
            ->value('attendees');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'owner_email' => 'owner@example.test',
                'comment' => 'Forwarded by characterization test.',
                'recipients' => [
                    ['email' => 'forwarded@example.test', 'name' => 'Forwarded Person'],
                ],
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'graph_calendar_global_forward')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => 'graph_calendar_global_forward',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'calendar_account_id' => $event['calendar_account_id'],
        ]);
        $this->assertLatestActionJobPayload('graph_calendar_global_forward', $event['id'], [
            'provider_event_id' => 'graph-event-forward',
            'event_id' => $event['id'],
            'calendar_account_id' => $event['calendar_account_id'],
            'owner_email' => 'owner@example.test',
            'operation' => 'forward_invitation',
            'attendees_mutation' => false,
        ]);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'external_reference' => 'agenda-global:characterization',
        ]);
        $this->assertSame($storedAttendees, DB::table('calendar_events')->where('id', $event['id'])->value('attendees'));
        $this->assertSame(
            $storedReadModelAttendees,
            DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->value('attendees'),
        );

        Queue::assertPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_attendee_can_request_forward_for_linked_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerRespondingAttendee($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-forward-attendee');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'comment' => 'Forwarded by attendee.',
                'recipients' => [
                    ['email' => 'forwarded-attendee@example.test', 'name' => 'Forwarded Attendee'],
                ],
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('data.operation', 'graph_calendar_global_forward')
            ->assertJsonPath('data.status', 'pending');

        $this->assertLatestActionJobPayload('graph_calendar_global_forward', $event['id'], [
            'provider_event_id' => 'graph-event-forward-attendee',
            'owner_email' => 'owner@example.test',
            'operation' => 'forward_invitation',
            'attendees_mutation' => false,
        ]);
        Queue::assertPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_unrelated_mailbox_cannot_forward(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventGraphMetadata($event['id'], $this->nonOrganizerGraphMetadata());
        $this->linkEventToGraph($event['id'], 'graph-event-unrelated-forward');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'recipients' => [
                    ['email' => 'forwarded-unrelated@example.test'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.owner_email.0', 'The calendar account owner is not a participant of this event.');

        Queue::assertNotPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_event_without_participation_context_rejects_forward(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->setEventGraphMetadata($event['id'], []);
        $this->setEventAttendees($event['id'], []);
        $this->linkEventToGraph($event['id'], 'graph-event-no-participants-forward');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'recipients' => [
                    ['email' => 'forwarded-no-context@example.test'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('details.event_id.0', 'The event must have organizer or attendees before it can be forwarded.');

        Queue::assertNotPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_forward_rejects_invalid_recipient_email(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerForwardingOrganizer($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-invalid-forward-recipient');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'recipients' => [
                    ['email' => 'invalid-email'],
                ],
            ])
            ->assertUnprocessable();

        $this->assertNotEmpty($response->json('details')['recipients.0.email'] ?? null);
        Queue::assertNotPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_forward_rejects_duplicate_recipients(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerForwardingOrganizer($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-duplicate-forward-recipient');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'recipients' => [
                    ['email' => 'duplicate@example.test'],
                    ['email' => 'DUPLICATE@example.test'],
                ],
            ])
            ->assertUnprocessable();

        $this->assertSame(
            'Forward recipients must not contain duplicate emails.',
            $response->json('details')['recipients.1.email'][0] ?? null,
        );

        Queue::assertNotPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_forward_rejects_recipient_equal_to_owner_email(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->makeOwnerForwardingOrganizer($event['id']);
        $this->linkEventToGraph($event['id'], 'graph-event-owner-forward-recipient');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/forward', [
                'recipients' => [
                    ['email' => 'OWNER@example.test'],
                ],
            ])
            ->assertUnprocessable();

        $this->assertSame(
            'Forward recipients must not include the calendar account owner.',
            $response->json('details')['recipients.0.email'][0] ?? null,
        );

        Queue::assertNotPushed(DispatchForwardCalendarGlobalGraphEventJob::class);
    }

    public function test_calendar_global_actions_reject_mismatched_owner_email(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-owner-mismatch');
        Queue::fake();

        foreach (['respond', 'cancel', 'forward'] as $action) {
            $response = $this
                ->withHeaders($this->calendarGlobalHeaders())
                ->postJson('/api/events/'.$event['id'].'/'.$action, array_merge(
                    $this->actionPayload($action),
                    ['owner_email' => 'another.owner@example.test'],
                ));

            $response
                ->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonPath('error_code', 'VALIDATION_FAILED')
                ->assertJsonPath(
                    'details.owner_email.0',
                    'The informed owner_email does not match the event calendar account owner.',
                );

            $this->assertDatabaseMissing('sync_jobs', [
                'job_type' => 'graph_calendar_global_'.$action,
                'payload->event_id' => $event['id'],
            ]);
        }

        Queue::assertNothingPushed();
    }

    public function test_calendar_global_actions_reject_events_without_source_grant(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->setEventSource($event['id'], 'home_office');
        $this->linkEventToGraph($event['id'], 'graph-home-office-action');

        $this->assertActionForbiddenForEvent($event['id'], 'respond');
        $this->assertActionForbiddenForEvent($event['id'], 'cancel');
        $this->assertActionForbiddenForEvent($event['id'], 'forward');
    }

    public function test_calendar_global_actions_reject_other_source_events_without_source_grant(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->setEventSource($event['id'], 'other_system');
        $this->linkEventToGraph($event['id'], 'graph-other-source-action');

        $this->assertActionForbiddenForEvent($event['id'], 'respond');
        $this->assertActionForbiddenForEvent($event['id'], 'cancel');
        $this->assertActionForbiddenForEvent($event['id'], 'forward');
    }

    public function test_calendar_global_actions_accept_events_from_allowed_graph_source(): void
    {
        $respondEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($respondEvent['id'], 'microsoft_graph');
        $this->linkEventToGraph($respondEvent['id'], 'graph-source-respond-action');
        $this->assertActionAcceptedForEvent($respondEvent['id'], 'respond', 'graph_calendar_global_respond');

        $cancelEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($cancelEvent['id'], 'microsoft_graph');
        $this->linkEventToGraph($cancelEvent['id'], 'graph-source-cancel-action');
        $this->assertActionAcceptedForEvent($cancelEvent['id'], 'cancel', 'graph_calendar_global_cancel');

        $forwardEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($forwardEvent['id'], 'microsoft_graph');
        $this->linkEventToGraph($forwardEvent['id'], 'graph-source-forward-action');
        $this->assertActionAcceptedForEvent($forwardEvent['id'], 'forward', 'graph_calendar_global_forward');
    }

    public function test_calendar_global_actions_do_not_depend_on_event_type(): void
    {
        $respondEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($respondEvent['id'], 'calendar_global');
        $this->linkEventToGraph($respondEvent['id'], 'graph-generic-respond-action');
        $this->assertActionAcceptedForEvent($respondEvent['id'], 'respond', 'graph_calendar_global_respond');

        $cancelEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($cancelEvent['id'], 'calendar_global');
        $this->linkEventToGraph($cancelEvent['id'], 'graph-generic-cancel-action');
        $this->assertActionAcceptedForEvent($cancelEvent['id'], 'cancel', 'graph_calendar_global_cancel');

        $forwardEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($forwardEvent['id'], 'calendar_global');
        $this->linkEventToGraph($forwardEvent['id'], 'graph-generic-forward-action');
        $this->assertActionAcceptedForEvent($forwardEvent['id'], 'forward', 'graph_calendar_global_forward');
    }

    public function test_calendar_global_actions_reject_events_without_active_graph_link(): void
    {
        $eventWithoutLink = $this->createCalendarGlobalEvent();
        $this->assertActionRejectedForEvent($eventWithoutLink['id'], 'respond', 'The event does not have an active Microsoft Graph link.');
        $this->assertActionRejectedForEvent($eventWithoutLink['id'], 'forward', 'The event does not have an active Microsoft Graph link.');

        $eventWithDeletedLink = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($eventWithDeletedLink['id'], 'graph-deleted-action', 'deleted');
        $this->assertActionRejectedForEvent($eventWithDeletedLink['id'], 'cancel', 'The event does not have an active Microsoft Graph link.');
        $this->assertActionRejectedForEvent($eventWithDeletedLink['id'], 'forward', 'The event does not have an active Microsoft Graph link.');
    }

    public function test_calendar_global_actions_accept_event_from_allowed_graph_source(): void
    {
        $respondEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($respondEvent['id'], 'microsoft_graph');
        $this->linkEventToGraph($respondEvent['id'], 'graph-personal-respond-action');
        $this->assertActionAcceptedForEvent($respondEvent['id'], 'respond', 'graph_calendar_global_respond');

        $cancelEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($cancelEvent['id'], 'microsoft_graph');
        $this->linkEventToGraph($cancelEvent['id'], 'graph-personal-cancel-action');
        $this->assertActionAcceptedForEvent($cancelEvent['id'], 'cancel', 'graph_calendar_global_cancel');

        $forwardEvent = $this->createCalendarGlobalEvent();
        $this->setEventSource($forwardEvent['id'], 'microsoft_graph');
        $this->linkEventToGraph($forwardEvent['id'], 'graph-personal-forward-action');
        $this->assertActionAcceptedForEvent($forwardEvent['id'], 'forward', 'graph_calendar_global_forward');
    }

    public function test_calendar_global_cancel_rejects_non_organizer_event(): void
    {
        $event = $this->createCalendarGlobalEvent();
        $this->setEventGraphMetadata($event['id'], [
            'is_organizer' => false,
            'organizer' => [
                'email' => 'another.organizer@example.test',
                'name' => 'Another Organizer',
            ],
        ]);
        $this->linkEventToGraph($event['id'], 'graph-non-organizer-cancel');

        $this->assertActionRejectedForEvent($event['id'], 'cancel', 'Only the event organizer can cancel this event.');
    }

    public function test_calendar_global_action_routes_require_their_scopes(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $this->linkEventToGraph($event['id'], 'graph-event-scope');

        $response = $this
            ->withHeaders($this->limitedCalendarGlobalHeaders())
            ->postJson('/api/events/'.$event['id'].'/respond', [
                'action' => 'accept',
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_SCOPE_REQUIRED');
    }

    public function test_sync_account_recovery_clears_rate_limit_and_fails_only_stale_sync_jobs(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $calendarAccountId = $event['calendar_account_id'];
        $staleFullJobId = (string) Str::uuid();
        $freshIncrementalJobId = (string) Str::uuid();
        $staleGraphCreateJobId = (string) Str::uuid();
        $rateLimitKey = 'graph:rate:calendar_global:owner@example.test:'.now()->format('YmdHi');

        DB::table('sync_jobs')->insert([
            [
                'id' => $staleFullJobId,
                'job_type' => 'sync_full_account',
                'source_system' => 'calendar_global',
                'status' => 'processing',
                'provider' => 'microsoft_graph',
                'calendar_account_id' => $calendarAccountId,
                'started_at' => now()->subMinutes(20),
                'finished_at' => null,
                'processed_count' => 0,
                'failed_count' => 0,
                'error_code' => null,
                'error_message' => null,
                'payload' => json_encode(['calendar_account_id' => $calendarAccountId], JSON_THROW_ON_ERROR),
                'created_at' => now()->subMinutes(20),
                'updated_at' => now()->subMinutes(20),
            ],
            [
                'id' => $freshIncrementalJobId,
                'job_type' => 'sync_incremental_account',
                'source_system' => 'calendar_global',
                'status' => 'pending',
                'provider' => 'microsoft_graph',
                'calendar_account_id' => $calendarAccountId,
                'started_at' => null,
                'finished_at' => null,
                'processed_count' => 0,
                'failed_count' => 0,
                'error_code' => null,
                'error_message' => null,
                'payload' => json_encode(['calendar_account_id' => $calendarAccountId], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $staleGraphCreateJobId,
                'job_type' => 'graph_calendar_global_create',
                'source_system' => 'calendar_global',
                'status' => 'processing',
                'provider' => 'microsoft_graph',
                'calendar_account_id' => $calendarAccountId,
                'started_at' => now()->subMinutes(20),
                'finished_at' => null,
                'processed_count' => 0,
                'failed_count' => 0,
                'error_code' => null,
                'error_message' => null,
                'payload' => json_encode(['event_id' => $event['id']], JSON_THROW_ON_ERROR),
                'created_at' => now()->subMinutes(20),
                'updated_at' => now()->subMinutes(20),
            ],
        ]);
        Cache::store((string) config('cache.default'))->put($rateLimitKey, 61, now()->addMinute());

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/sync/accounts/'.$calendarAccountId.'/recover', [
                'min_age_seconds' => 300,
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'sync_account_recovery')
            ->assertJsonPath('data.rate_limit_buckets_cleared', 1)
            ->assertJsonPath('data.active_sync_jobs_marked_failed', 1)
            ->assertJsonPath('data.active_sync_jobs_remaining', 1);
        $this->assertContains($staleFullJobId, $response->json('data.failed_sync_job_ids'));
        $this->assertNotContains($freshIncrementalJobId, $response->json('data.failed_sync_job_ids'));
        $this->assertNull(Cache::store((string) config('cache.default'))->get($rateLimitKey));
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $staleFullJobId,
            'status' => 'failed',
            'error_code' => 'SYNC_ADMIN_RECOVERY',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $freshIncrementalJobId,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $staleGraphCreateJobId,
            'status' => 'processing',
        ]);
    }

    public function test_sync_account_recovery_force_fails_active_account_sync_jobs(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $calendarAccountId = $event['calendar_account_id'];
        $freshIncrementalJobId = (string) Str::uuid();

        DB::table('sync_jobs')->insert([
            'id' => $freshIncrementalJobId,
            'job_type' => 'sync_incremental_account',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $calendarAccountId,
            'started_at' => null,
            'finished_at' => null,
            'processed_count' => 0,
            'failed_count' => 0,
            'error_code' => null,
            'error_message' => null,
            'payload' => json_encode(['calendar_account_id' => $calendarAccountId], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/sync/accounts/'.$calendarAccountId.'/recover', [
                'force' => true,
                'clear_rate_limit' => false,
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.force', true)
            ->assertJsonPath('data.rate_limit_buckets_cleared', 0)
            ->assertJsonPath('data.active_sync_jobs_marked_failed', 1)
            ->assertJsonPath('data.active_sync_jobs_remaining', 0);
        $this->assertContains($freshIncrementalJobId, $response->json('data.failed_sync_job_ids'));
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $freshIncrementalJobId,
            'status' => 'failed',
            'error_code' => 'SYNC_ADMIN_RECOVERY',
        ]);
    }

    public function test_calendar_global_can_request_range_sync_for_account(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();
        $calendarAccountId = $event['calendar_account_id'];

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/sync/accounts/'.$calendarAccountId.'/range', [
                'starts_at' => '2026-04-01T00:00:00-03:00',
                'ends_at' => '2026-04-30T23:59:59-03:00',
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'sync_range_account')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.starts_at', '2026-04-01T00:00:00-03:00')
            ->assertJsonPath('data.ends_at', '2026-04-30T23:59:59-03:00');

        $syncJobId = $response->json('data.sync_job_id');
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJobId,
            'job_type' => 'sync_range_account',
            'source_system' => 'calendar_global',
            'status' => 'pending',
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $calendarAccountId,
            'payload->starts_at' => '2026-04-01T00:00:00-03:00',
            'payload->ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'sync_range_request',
            'entity_id' => $calendarAccountId,
            'status' => 'pending',
        ]);
        Queue::assertPushed(DispatchRangeSyncForCalendarAccountJob::class);
    }

    public function test_calendar_global_range_sync_rejects_invalid_range(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/sync/accounts/'.$event['calendar_account_id'].'/range', [
                'starts_at' => '2026-04-30T23:59:59-03:00',
                'ends_at' => '2026-04-01T00:00:00-03:00',
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['ends_at']]);

        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'sync_range_account',
        ]);
        Queue::assertNotPushed(DispatchRangeSyncForCalendarAccountJob::class);
    }

    public function test_calendar_global_range_sync_requires_sync_admin_scope(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->limitedCalendarGlobalHeaders())
            ->postJson('/api/sync/accounts/'.$event['calendar_account_id'].'/range', [
                'starts_at' => '2026-04-01T00:00:00-03:00',
                'ends_at' => '2026-04-30T23:59:59-03:00',
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_SCOPE_REQUIRED');

        Queue::assertNotPushed(DispatchRangeSyncForCalendarAccountJob::class);
    }

    public function test_calendar_global_range_sync_allows_home_office_with_sync_admin_scope(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent();

        $response = $this
            ->withHeaders($this->homeOfficeHeaders())
            ->postJson('/api/sync/accounts/'.$event['calendar_account_id'].'/range', [
                'starts_at' => '2026-04-01T00:00:00-03:00',
                'ends_at' => '2026-04-30T23:59:59-03:00',
            ]);

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', 'sync_range_account');

        Queue::assertPushed(DispatchRangeSyncForCalendarAccountJob::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function legacyEventTypeProvider(): array
    {
        return [
            'personal event' => ['personal_event'],
            'home office' => ['home_office'],
            'holiday' => ['holiday'],
            'blackout period' => ['blackout_period'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{id: string, calendar_account_id: string}
     */
    private function createCalendarGlobalEvent(array $overrides = []): array
    {
        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload(array_merge([
                'idempotency_key' => 'calendar-global-'.(string) Str::uuid(),
            ], $overrides)));

        $response->assertCreated();

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function calendarGlobalPayload(array $overrides = []): array
    {
        $payload = array_replace_recursive([
            'owner_email' => 'owner@example.test',
            'title' => 'Calendar Global planning',
            'description' => '<p>Planning session</p>',
            'description_format' => 'html',
            'response_requested' => true,
            'allow_new_time_proposals' => true,
            'hide_attendees' => false,
            'importance' => 'high',
            'sensitivity' => 'confidential',
            'show_as' => 'busy',
            'starts_at' => '2026-04-08T10:00:00-03:00',
            'ends_at' => '2026-04-08T11:30:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'external_reference' => 'agenda-global:characterization',
            'metadata' => [
                'source' => 'characterization-test',
            ],
            'organization' => [
                'team_code' => 'TEAM-A',
                'team_name' => 'Team A',
                'sector_code' => 'SECTOR-1',
                'sector_name' => 'Operations',
                'leader_email' => 'leader@example.test',
            ],
            'location' => [
                'display_name' => 'Room 10',
                'address' => [
                    'city' => 'Sao Paulo',
                    'country_or_region' => 'Brazil',
                ],
            ],
            'locations' => [
                ['display_name' => 'Room 10'],
                ['display_name' => 'Teams'],
            ],
            'attendees' => [
                ['email' => 'required@example.test', 'name' => 'Required', 'type' => 'required'],
                ['email' => 'optional@example.test', 'name' => 'Optional', 'type' => 'optional'],
            ],
            'is_online_meeting' => true,
            'online_meeting_provider' => 'teams_for_business',
        ], $overrides);

        $this->createCalendarAccountForPayload($payload);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createCalendarAccountForPayload(array $payload): void
    {
        $ownerEmail = mb_strtolower((string) ($payload['owner_email'] ?? ''));

        if ($ownerEmail === '' || DB::table('calendar_accounts')->where('owner_email', $ownerEmail)->exists()) {
            return;
        }

        $organization = is_array($payload['organization'] ?? null) ? $payload['organization'] : [];
        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $this->normalizeOrganizationCode($organization['team_code'] ?? 'TEAM-A'),
            'team_name' => $organization['team_name'] ?? 'Team A',
            'sector_code' => $this->normalizeOrganizationCode($organization['sector_code'] ?? 'SECTOR-1'),
            'sector_name' => $organization['sector_name'] ?? 'Operations',
            'leader_email' => $organization['leader_email'] ?? 'leader@example.test',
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

    private function normalizeOrganizationCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }

    private function linkEventToGraph(string $eventId, string $providerEventId, string $linkStatus = 'linked'): void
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

        DB::table('calendar_event_read_models')
            ->where('calendar_event_id', $eventId)
            ->update([
                'provider_event_id' => $providerEventId,
                'updated_at' => now(),
            ]);
    }

    private function latestSyncJobIdForEvent(string $eventId, string $jobType): string
    {
        $syncJobId = DB::table('sync_jobs')
            ->where('job_type', $jobType)
            ->where(function ($query) use ($eventId): void {
                $query
                    ->where('payload->event_id', $eventId)
                    ->orWhere('payload->calendar_event_id', $eventId);
            })
            ->latest('created_at')
            ->value('id');

        $this->assertIsString($syncJobId);

        return $syncJobId;
    }

    /**
     * @param  array{id: string, calendar_account_id: string}  $event
     */
    private function insertGraphJobForEvent(
        array $event,
        string $jobType,
        string $status,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): string {
        $jobId = (string) Str::uuid();
        $now = now()->addSecond();

        DB::table('sync_jobs')->insert([
            'id' => $jobId,
            'job_type' => $jobType,
            'source_system' => 'calendar_global',
            'status' => $status,
            'provider' => 'microsoft_graph',
            'calendar_account_id' => $event['calendar_account_id'],
            'started_at' => $status === 'processing' ? $now : null,
            'finished_at' => in_array($status, ['completed', 'failed'], true) ? $now : null,
            'checkpoint_token' => null,
            'processed_count' => $status === 'completed' ? 1 : 0,
            'failed_count' => $status === 'failed' ? 1 : 0,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'payload' => json_encode([
                'event_id' => $event['id'],
                'calendar_event_id' => $event['id'],
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $jobId;
    }

    private function markLatestGraphJobCompleted(string $eventId, string $jobType): void
    {
        $completedAt = now()->subSecond();

        DB::table('sync_jobs')
            ->where('id', $this->latestSyncJobIdForEvent($eventId, $jobType))
            ->update([
                'status' => 'completed',
                'finished_at' => $completedAt,
                'processed_count' => 1,
                'updated_at' => $completedAt,
            ]);
    }

    private function setEventSource(string $eventId, string $sourceSystem): void
    {
        DB::table('calendar_events')->where('id', $eventId)->update([
            'source_system' => $sourceSystem,
            'updated_at' => now(),
        ]);

        DB::table('calendar_event_read_models')->where('calendar_event_id', $eventId)->update([
            'source_system' => $sourceSystem,
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     */
    private function setEventAttendees(string $eventId, ?array $attendees): void
    {
        $encoded = $attendees === null ? null : json_encode($attendees, JSON_THROW_ON_ERROR);

        DB::table('calendar_events')->where('id', $eventId)->update([
            'attendees' => $encoded,
            'updated_at' => now(),
        ]);

        DB::table('calendar_event_read_models')->where('calendar_event_id', $eventId)->update([
            'attendees' => $encoded,
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $graphMetadata
     */
    private function setEventGraphMetadata(string $eventId, array $graphMetadata): void
    {
        $metadata = ['_graph_event' => $graphMetadata];

        DB::table('calendar_events')->where('id', $eventId)->update([
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'response_requested' => $graphMetadata['response_requested'] ?? true,
            'allow_new_time_proposals' => $graphMetadata['allow_new_time_proposals'] ?? true,
            'is_organizer' => $graphMetadata['is_organizer'] ?? null,
            'organizer' => json_encode($graphMetadata['organizer'] ?? null, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        DB::table('calendar_event_read_models')->where('calendar_event_id', $eventId)->update([
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'response_requested' => $graphMetadata['response_requested'] ?? true,
            'allow_new_time_proposals' => $graphMetadata['allow_new_time_proposals'] ?? true,
            'is_organizer' => $graphMetadata['is_organizer'] ?? null,
            'organizer' => json_encode($graphMetadata['organizer'] ?? null, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $expectedPayload
     */
    private function assertLatestActionJobPayload(string $jobType, string $eventId, array $expectedPayload): void
    {
        $payload = DB::table('sync_jobs')
            ->where('job_type', $jobType)
            ->where('payload->event_id', $eventId)
            ->latest('created_at')
            ->value('payload');

        $this->assertIsString($payload);
        $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        foreach ($expectedPayload as $key => $value) {
            $this->assertSame($value, $decoded[$key] ?? null);
        }
    }

    private function assertActionRejectedForEvent(
        string $eventId,
        string $action,
        ?string $expectedMessage = null,
    ): void {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$eventId.'/'.$action, $this->actionPayload($action));

        $response
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['details' => ['event_id']]);

        if ($expectedMessage !== null) {
            $response->assertJsonPath('details.event_id.0', $expectedMessage);
        }

        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_'.$action,
            'payload->event_id' => $eventId,
        ]);
        Queue::assertNothingPushed();
    }

    private function assertActionForbiddenForEvent(string $eventId, string $action): void
    {
        Queue::fake();

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$eventId.'/'.$action, $this->actionPayload($action));

        $response
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertDatabaseMissing('sync_jobs', [
            'job_type' => 'graph_calendar_global_'.$action,
            'payload->event_id' => $eventId,
        ]);
        Queue::assertNothingPushed();
    }

    private function assertActionAcceptedForEvent(string $eventId, string $action, string $expectedOperation): void
    {
        Queue::fake();
        $expectedSourceSystem = (string) DB::table('calendar_events')->where('id', $eventId)->value('source_system');

        if ($action === 'respond') {
            $this->makeOwnerRespondingAttendee($eventId);
        }

        if ($action === 'forward') {
            $this->makeOwnerForwardingOrganizer($eventId);
        }

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events/'.$eventId.'/'.$action, $this->actionPayload($action));

        $response
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operation', $expectedOperation)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('sync_jobs', [
            'job_type' => $expectedOperation,
            'source_system' => $expectedSourceSystem,
            'status' => 'pending',
            'payload->event_id' => $eventId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function actionPayload(string $action): array
    {
        return match ($action) {
            'respond' => [
                'action' => 'accept',
                'comment' => 'Accepted by negative action test.',
                'send_response' => true,
            ],
            'cancel' => [
                'comment' => 'Cancelled by negative action test.',
            ],
            'forward' => [
                'comment' => 'Forwarded by negative action test.',
                'recipients' => [
                    ['email' => 'forwarded-negative@example.test', 'name' => 'Forwarded Negative'],
                ],
            ],
            default => [],
        };
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function ownerAttendees(string $ownerEmail = 'owner@example.test'): array
    {
        return [
            ['email' => $ownerEmail, 'name' => 'Owner', 'type' => 'required'],
            ['email' => 'optional@example.test', 'name' => 'Optional', 'type' => 'optional'],
        ];
    }

    private function makeOwnerRespondingAttendee(string $eventId, string $ownerEmail = 'owner@example.test'): void
    {
        $this->setEventAttendees($eventId, $this->ownerAttendees($ownerEmail));
        $this->setEventGraphMetadata($eventId, $this->nonOrganizerGraphMetadata());
    }

    private function makeOwnerForwardingOrganizer(string $eventId, string $ownerEmail = 'owner@example.test'): void
    {
        $this->setEventGraphMetadata($eventId, [
            'is_organizer' => true,
            'organizer' => [
                'email' => $ownerEmail,
                'name' => 'Owner',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function nonOrganizerGraphMetadata(): array
    {
        return [
            'is_organizer' => false,
            'organizer' => [
                'email' => 'organizer@example.test',
                'name' => 'Organizer',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function weeklyRecurrence(): array
    {
        return [
            'pattern' => [
                'type' => 'weekly',
                'interval' => 1,
                'days_of_week' => ['wednesday'],
                'first_day_of_week' => 'monday',
            ],
            'range' => [
                'type' => 'end_date',
                'start_date' => '2026-04-08',
                'end_date' => '2026-04-29',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function storedRecurrence(string $table, string $keyColumn, string $keyValue): ?array
    {
        $value = DB::table($table)->where($keyColumn, $keyValue)->value('recurrence');

        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        return json_decode((string) $value, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validRecurrencePatternTypeProvider(): array
    {
        return [
            'daily' => ['daily'],
            'weekly' => ['weekly'],
            'absolute_monthly' => ['absolute_monthly'],
            'relative_monthly' => ['relative_monthly'],
            'absolute_yearly' => ['absolute_yearly'],
            'relative_yearly' => ['relative_yearly'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validRecurrenceRangeTypeProvider(): array
    {
        return [
            'end_date' => ['end_date'],
            'no_end' => ['no_end'],
            'numbered' => ['numbered'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function graphPatternAliasProvider(): array
    {
        return [
            'absoluteMonthly' => ['absoluteMonthly'],
            'relativeMonthly' => ['relativeMonthly'],
            'absoluteYearly' => ['absoluteYearly'],
            'relativeYearly' => ['relativeYearly'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function graphRangeAliasProvider(): array
    {
        return [
            'endDate' => ['endDate'],
            'noEnd' => ['noEnd'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recurrenceForPatternType(string $patternType): array
    {
        $pattern = [
            'type' => $patternType,
            'interval' => 1,
        ];

        if (in_array($patternType, ['absolute_yearly', 'relative_yearly'], true)) {
            $pattern['month'] = 4;
        }

        if (in_array($patternType, ['absolute_monthly', 'absolute_yearly'], true)) {
            $pattern['day_of_month'] = 8;
        }

        if (in_array($patternType, ['weekly', 'relative_monthly', 'relative_yearly'], true)) {
            $pattern['days_of_week'] = ['wednesday'];
        }

        if (in_array($patternType, ['relative_monthly', 'relative_yearly'], true)) {
            $pattern['index'] = 'first';
        }

        return [
            'pattern' => $pattern,
            'range' => [
                'type' => 'end_date',
                'start_date' => '2026-04-08',
                'end_date' => '2026-04-29',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recurrenceForRangeType(string $rangeType): array
    {
        $range = [
            'type' => $rangeType,
            'start_date' => '2026-04-08',
        ];

        if ($rangeType === 'end_date') {
            $range['end_date'] = '2026-04-29';
        }

        if ($rangeType === 'numbered') {
            $range['number_of_occurrences'] = 5;
        }

        return [
            'pattern' => [
                'type' => 'daily',
                'interval' => 1,
            ],
            'range' => $range,
        ];
    }
}
