<?php

namespace Tests\Feature;

use App\Application\Contracts\GraphCategoryProvisionerInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\Services\CalendarAccountGraphSyncExecutionService;
use App\Application\Services\GraphEventSyncOperationService;
use App\Domain\CalendarEvent\Entities\EventLink;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphCalendarClient;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphEnsureCategoryRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphCalendarRequestConfigurationFactory;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphRateLimitException;
use App\Integrations\MicrosoftGraph\Mappers\MicrosoftGraphEventMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class GraphEventLinkSafetyTest extends TestCase
{
    use RefreshDatabase;

    private RecordingGraphEventProvider $graphProvider;
    private RecordingGraphCategoryProvisioner $categoryProvisioner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->graphProvider = new RecordingGraphEventProvider();
        $this->categoryProvisioner = new RecordingGraphCategoryProvisioner();
        $this->app->instance(GraphEventProviderInterface::class, $this->graphProvider);
        $this->app->instance(GraphCategoryProvisionerInterface::class, $this->categoryProvisioner);
    }

    public function test_calendar_global_update_with_existing_event_link_uses_graph_update_not_create(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:update-existing-link');
        $this->linkEventToGraph($event['id'], 'graph-existing-update');
        $syncJob = $this->createSyncJob('graph_event_update', $event);

        $this->app->make(GraphEventSyncOperationService::class)
            ->executeUpdate($event['id'], $syncJob->id, 'calendar_global');

        $this->assertSame(0, $this->graphProvider->createCalls);
        $this->assertSame(1, $this->graphProvider->updateCalls);
        $this->assertSame('graph-existing-update', $this->graphProvider->lastUpdateRequest?->providerEventId);
        $this->assertSame([['userId' => 'graph-owner-id', 'displayName' => 'Calendar Global']], $this->categoryProvisioner->requests);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-existing-update',
            'link_status' => 'updated',
        ]);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'external_reference' => 'agenda-global:update-existing-link',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJob->id,
            'status' => 'completed',
        ]);
    }

    public function test_calendar_global_update_without_event_link_does_not_create_duplicate_graph_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('graph-lost-link');
        $syncJob = $this->createSyncJob('graph_event_update', $event);

        try {
            $this->app->make(GraphEventSyncOperationService::class)
                ->executeUpdate($event['id'], $syncJob->id, 'calendar_global');

            $this->fail('Expected GraphPermanentException.');
        } catch (GraphPermanentException $exception) {
            $this->assertSame('GRAPH_LINK_REQUIRED_FOR_UPDATE', $exception->errorCode);
            $this->assertSame(409, $exception->statusCode);
        }

        $this->assertSame(0, $this->graphProvider->createCalls);
        $this->assertSame(0, $this->graphProvider->updateCalls);
        $this->assertDatabaseMissing('event_links', [
            'calendar_event_id' => $event['id'],
            'provider' => 'microsoft_graph',
        ]);
    }

    public function test_calendar_global_create_creates_event_link_and_preserves_business_external_reference(): void
    {
        Queue::fake();
        $this->graphProvider->createdProviderEventId = 'graph-created-link';
        $event = $this->createCalendarGlobalEvent('agenda-global:create-link');
        $syncJob = $this->latestSyncJobForEvent($event, 'graph_event_create');

        $this->app->make(GraphEventSyncOperationService::class)
            ->executeCreate($event['id'], $syncJob->id, 'calendar_global');

        $this->assertSame(1, $this->graphProvider->createCalls);
        $this->assertSame([['userId' => 'graph-owner-id', 'displayName' => 'Calendar Global']], $this->categoryProvisioner->requests);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-created-link',
            'link_status' => 'linked',
        ]);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'external_reference' => 'agenda-global:create-link',
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-created-link',
        ]);
    }

    public function test_calendar_global_create_maps_supported_recurrences_to_graph_payload(): void
    {
        Queue::fake();

        $cases = [
            'weekly' => [
                $this->weeklyRecurrence(),
                [
                    'pattern' => [
                        'type' => 'weekly',
                        'interval' => 1,
                        'daysOfWeek' => ['wednesday'],
                        'firstDayOfWeek' => 'monday',
                    ],
                    'range' => [
                        'type' => 'endDate',
                        'startDate' => '2026-04-08',
                        'endDate' => '2026-04-29',
                    ],
                ],
            ],
            'daily' => [
                [
                    'pattern' => [
                        'type' => 'daily',
                        'interval' => 1,
                    ],
                    'range' => [
                        'type' => 'no_end',
                        'start_date' => '2026-04-08',
                    ],
                ],
                [
                    'pattern' => [
                        'type' => 'daily',
                        'interval' => 1,
                    ],
                    'range' => [
                        'type' => 'noEnd',
                        'startDate' => '2026-04-08',
                    ],
                ],
            ],
            'absolute_monthly' => [
                $this->recurrenceForPatternType('absolute_monthly'),
                [
                    'pattern' => [
                        'type' => 'absoluteMonthly',
                        'interval' => 1,
                        'dayOfMonth' => 8,
                    ],
                    'range' => [
                        'type' => 'endDate',
                        'startDate' => '2026-04-08',
                        'endDate' => '2026-04-29',
                    ],
                ],
            ],
            'relative_monthly' => [
                $this->recurrenceForPatternType('relative_monthly'),
                [
                    'pattern' => [
                        'type' => 'relativeMonthly',
                        'interval' => 1,
                        'daysOfWeek' => ['wednesday'],
                        'index' => 'first',
                    ],
                    'range' => [
                        'type' => 'endDate',
                        'startDate' => '2026-04-08',
                        'endDate' => '2026-04-29',
                    ],
                ],
            ],
        ];

        foreach ($cases as $case => [$recurrence, $expectedGraphRecurrence]) {
            $this->graphProvider->createdProviderEventId = 'graph-created-recurrence-'.$case;
            $event = $this->createCalendarGlobalEvent(
                'agenda-global:create-recurrence-'.$case,
                ['recurrence' => $recurrence],
            );
            $syncJob = $this->latestSyncJobForEvent($event, 'graph_event_create');

            $this->app->make(GraphEventSyncOperationService::class)
                ->executeCreate($event['id'], $syncJob->id, 'calendar_global');

            $payload = $this->graphPayloadForLastCreate();
            $this->assertSame($expectedGraphRecurrence, $payload['recurrence']);
        }
    }

    public function test_calendar_global_create_maps_attendees_locations_and_online_meeting_to_graph_payload(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:create-complex-fields', [
            'location' => [
                'display_name' => 'Main Room',
                'address' => [
                    'street' => 'Av Paulista',
                    'city' => 'Sao Paulo',
                    'state' => 'SP',
                    'postal_code' => '01310-000',
                    'country_or_region' => 'Brazil',
                ],
            ],
            'locations' => [
                [
                    'display_name' => 'Main Room',
                    'address' => [
                        'street' => 'Av Paulista',
                        'city' => 'Sao Paulo',
                        'state' => 'SP',
                        'postal_code' => '01310-000',
                        'country_or_region' => 'Brazil',
                    ],
                ],
                ['display_name' => 'Teams'],
            ],
            'attendees' => [
                ['email' => 'required@example.test', 'name' => 'Required Person', 'type' => 'required'],
                ['email' => 'optional@example.test', 'name' => 'Optional Person', 'type' => 'optional'],
            ],
            'is_online_meeting' => true,
            'online_meeting_provider' => 'teams_for_business',
        ]);
        $syncJob = $this->latestSyncJobForEvent($event, 'graph_event_create');

        $this->app->make(GraphEventSyncOperationService::class)
            ->executeCreate($event['id'], $syncJob->id, 'calendar_global');

        $payload = $this->graphPayloadForLastCreate();
        $this->assertSame('Main Room', $payload['location']['displayName']);
        $this->assertSame('01310-000', $payload['location']['address']['postalCode']);
        $this->assertSame('Brazil', $payload['location']['address']['countryOrRegion']);
        $this->assertSame('Teams', $payload['locations'][1]['displayName']);
        $this->assertSame('required@example.test', $payload['attendees'][0]['emailAddress']['address']);
        $this->assertSame('Required Person', $payload['attendees'][0]['emailAddress']['name']);
        $this->assertSame('required', $payload['attendees'][0]['type']);
        $this->assertSame('optional', $payload['attendees'][1]['type']);
        $this->assertTrue($payload['isOnlineMeeting']);
        $this->assertSame('teamsForBusiness', $payload['onlineMeetingProvider']);
    }

    public function test_calendar_global_update_maps_recurrence_to_graph_payload(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:update-recurrence');
        $this->linkEventToGraph($event['id'], 'graph-update-recurrence');
        $recurrence = $this->recurrenceForPatternType('relative_monthly');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'recurrence' => $recurrence,
            ]);

        $response->assertOk();

        $syncJob = $this->latestSyncJobForEvent($event, 'graph_event_update');
        $this->app->make(GraphEventSyncOperationService::class)
            ->executeUpdate($event['id'], $syncJob->id, 'calendar_global');

        $payload = $this->graphPayloadForLastUpdate();
        $this->assertSame('relativeMonthly', $payload['recurrence']['pattern']['type']);
        $this->assertSame(['wednesday'], $payload['recurrence']['pattern']['daysOfWeek']);
        $this->assertSame('first', $payload['recurrence']['pattern']['index']);
        $this->assertSame('endDate', $payload['recurrence']['range']['type']);
    }

    public function test_calendar_global_update_with_null_recurrence_sends_graph_recurrence_clear(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:remove-recurrence', [
            'recurrence' => $this->weeklyRecurrence(),
        ]);
        $this->linkEventToGraph($event['id'], 'graph-remove-recurrence');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'recurrence' => null,
            ]);

        $response->assertOk();

        $syncJob = $this->latestSyncJobForEvent($event, 'graph_event_update');
        $this->app->make(GraphEventSyncOperationService::class)
            ->executeUpdate($event['id'], $syncJob->id, 'calendar_global');

        $payload = $this->graphPayloadForLastUpdate();
        $this->assertArrayHasKey('recurrence', $payload);
        $this->assertNull($payload['recurrence']);
        $this->assertNull($this->storedRecurrence('calendar_events', 'id', $event['id']));
        $this->assertNull($this->storedRecurrence('calendar_event_read_models', 'calendar_event_id', $event['id']));
    }

    public function test_calendar_global_update_with_null_complex_fields_sends_graph_clear_payload(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:clear-complex-fields', [
            'location' => ['display_name' => 'Room To Clear'],
            'locations' => [
                ['display_name' => 'Room To Clear'],
                ['display_name' => 'Teams To Clear'],
            ],
            'attendees' => [
                ['email' => 'clear.required@example.test', 'name' => 'Clear Required', 'type' => 'required'],
            ],
            'is_online_meeting' => true,
            'online_meeting_provider' => 'teams_for_business',
        ]);
        $this->linkEventToGraph($event['id'], 'graph-clear-complex-fields');

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], [
                'location' => null,
                'locations' => null,
                'attendees' => null,
                'is_online_meeting' => false,
                'online_meeting_provider' => 'unknown',
            ]);

        $response->assertOk();

        $syncJob = $this->latestSyncJobForEvent($event, 'graph_event_update');
        $this->app->make(GraphEventSyncOperationService::class)
            ->executeUpdate($event['id'], $syncJob->id, 'calendar_global');

        $payload = $this->graphPayloadForLastUpdate();
        $this->assertArrayHasKey('location', $payload);
        $this->assertNull($payload['location']);
        $this->assertSame([], $payload['locations']);
        $this->assertSame([], $payload['attendees']);
        $this->assertFalse($payload['isOnlineMeeting']);
        $this->assertSame('unknown', $payload['onlineMeetingProvider']);

        $stored = DB::table('calendar_events')->where('id', $event['id'])->first();
        $readModel = DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->first();
        $this->assertNull($stored->location);
        $this->assertNull($stored->locations);
        $this->assertNull($stored->attendees);
        $this->assertNull($readModel->location);
        $this->assertNull($readModel->locations);
        $this->assertNull($readModel->attendees);
    }

    public function test_graph_delta_with_existing_event_link_updates_linked_canonical_event(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:delta-linked');
        $this->linkEventToGraph($event['id'], 'graph-delta-linked');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-delta-linked', 'Updated from Graph'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Updated from Graph',
            'external_reference' => 'agenda-global:delta-linked',
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-delta-linked',
            'link_status' => 'updated',
        ]);
        $this->assertDatabaseCount('calendar_events', 1);
    }

    public function test_graph_payload_with_windows_timezone_is_mapped_to_iana(): void
    {
        $event = $this->app->make(MicrosoftGraphEventMapper::class)->fromGraphPayload([
            'id' => 'graph-windows-timezone',
            'subject' => 'Windows timezone payload',
            'start' => [
                'dateTime' => '2026-04-30T20:00:00',
                'timeZone' => 'E. South America Standard Time',
            ],
            'end' => [
                'dateTime' => '2026-04-30T21:00:00',
                'timeZone' => 'E. South America Standard Time',
            ],
            'originalStartTimeZone' => 'E. South America Standard Time',
            'originalEndTimeZone' => 'E. South America Standard Time',
        ]);

        $this->assertSame('America/Sao_Paulo', $event->timezone);
        $this->assertSame('E. South America Standard Time', $event->graphStartTimezone);
        $this->assertSame('windows_mapped_start', $event->timezoneResolution);
    }

    public function test_windows_timezone_mapper_resolves_common_windows_and_iana_timezones(): void
    {
        $mapper = app(\App\Support\Utils\WindowsTimeZoneMapper::class);

        $this->assertSame('America/Sao_Paulo', $mapper->toIana('E. South America Standard Time'));
        $this->assertSame('UTC', $mapper->toIana('UTC'));
        $this->assertSame('UTC', $mapper->toIana('Coordinated Universal Time'));
        $this->assertSame('America/Cayenne', $mapper->toIana('SA Eastern Standard Time'));
        $this->assertSame('America/Argentina/Buenos_Aires', $mapper->toIana('Argentina Standard Time'));
        $this->assertSame('America/Montevideo', $mapper->toIana('Montevideo Standard Time'));
        $this->assertSame('America/Asuncion', $mapper->toIana('Paraguay Standard Time'));
        $this->assertSame('America/Santiago', $mapper->toIana('Pacific SA Standard Time'));
        $this->assertSame('America/New_York', $mapper->toIana('Eastern Standard Time'));
        $this->assertSame('America/Chicago', $mapper->toIana('Central Standard Time'));
        $this->assertSame('America/Denver', $mapper->toIana('Mountain Standard Time'));
        $this->assertSame('America/Los_Angeles', $mapper->toIana('Pacific Standard Time'));
        $this->assertSame('Europe/London', $mapper->toIana('GMT Standard Time'));
        $this->assertSame('Europe/Berlin', $mapper->toIana('W. Europe Standard Time'));
        $this->assertSame('Europe/Paris', $mapper->toIana('Romance Standard Time'));
        $this->assertSame('Europe/Lisbon', $mapper->toIana('Europe/Lisbon'));
        $this->assertNull($mapper->toIana('Unknown Corporate Time'));
    }

    public function test_windows_timezone_mapper_allows_valid_config_override(): void
    {
        config(['services.microsoft_graph.windows_timezone_map' => [
            'Custom Corporate Time' => 'Europe/Lisbon',
            'Invalid Corporate Time' => 'Not/AZone',
        ]]);

        $mapper = app(\App\Support\Utils\WindowsTimeZoneMapper::class);

        $this->assertSame('Europe/Lisbon', $mapper->toIana('Custom Corporate Time'));
        $this->assertNull($mapper->toIana('Invalid Corporate Time'));
    }

    public function test_graph_sync_interprets_datetime_without_offset_in_resolved_graph_timezone(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-no-offset-windows-timezone',
                etag: 'etag-graph-no-offset-windows-timezone',
                webLink: 'https://graph.example.test/events/graph-no-offset-windows-timezone',
                subject: 'No offset Windows timezone',
                startsAt: '2026-04-30T20:00:00',
                endsAt: '2026-04-30T21:00:00',
                timezone: 'America/Sao_Paulo',
                graphStartTimezone: 'E. South America Standard Time',
                graphEndTimezone: 'E. South America Standard Time',
                originalStartTimezone: 'E. South America Standard Time',
                originalEndTimezone: 'E. South America Standard Time',
                timezoneResolution: 'windows_mapped_start',
                organizer: ['email' => 'organizer@example.test', 'name' => 'Organizer'],
            ),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-no-offset-windows-timezone')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $readModel = DB::table('calendar_event_read_models')->where('calendar_event_id', $eventId)->first();
        $metadata = $this->decodeJsonColumn($stored->metadata);

        $this->assertSame('America/Sao_Paulo', $stored->timezone);
        $this->assertSame('America/Sao_Paulo', $readModel->timezone);
        $this->assertSame('2026-04-30T20:00:00-03:00', (new \DateTimeImmutable((string) $stored->starts_at, new \DateTimeZone('America/Sao_Paulo')))->format(DATE_ATOM));
        $this->assertSame('2026-04-30T21:00:00-03:00', (new \DateTimeImmutable((string) $stored->ends_at, new \DateTimeZone('America/Sao_Paulo')))->format(DATE_ATOM));
        $this->assertSame('E. South America Standard Time', $metadata['graph_start_timezone']);
        $this->assertSame('windows_mapped_start', $metadata['graph_timezone_resolution']);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$eventId);

        $response
            ->assertOk()
            ->assertJsonPath('data.timezone', 'America/Sao_Paulo');
    }

    public function test_graph_payload_utc_datetime_with_original_timezone_keeps_correct_instant(): void
    {
        $accountId = $this->createCalendarAccount('eduarda.wrubleski@secullum.com.br');
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->app->make(MicrosoftGraphEventMapper::class)->fromGraphPayload([
                'id' => 'graph-utc-with-original-timezone',
                'changeKey' => 'etag-utc-with-original-timezone',
                'subject' => 'Medico',
                'start' => [
                    'dateTime' => '2026-06-10T20:30:00.0000000',
                    'timeZone' => 'UTC',
                ],
                'end' => [
                    'dateTime' => '2026-06-10T21:00:00.0000000',
                    'timeZone' => 'UTC',
                ],
                'originalStartTimeZone' => 'E. South America Standard Time',
                'originalEndTimeZone' => 'E. South America Standard Time',
                'isAllDay' => false,
                'organizer' => [
                    'emailAddress' => [
                        'address' => 'eduarda.wrubleski@secullum.com.br',
                        'name' => 'Eduarda Wrubleski',
                    ],
                ],
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-utc-with-original-timezone')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $metadata = $this->decodeJsonColumn($stored->metadata);

        $this->assertSame('America/Sao_Paulo', $stored->timezone);
        $this->assertSame('2026-06-10T17:30:00-03:00', (new \DateTimeImmutable((string) $stored->starts_at, new \DateTimeZone('America/Sao_Paulo')))->format(DATE_ATOM));
        $this->assertSame('2026-06-10T18:00:00-03:00', (new \DateTimeImmutable((string) $stored->ends_at, new \DateTimeZone('America/Sao_Paulo')))->format(DATE_ATOM));
        $this->assertSame('UTC', $metadata['graph_start_timezone']);
        $this->assertSame('E. South America Standard Time', $metadata['graph_original_start_timezone']);
        $this->assertSame('windows_mapped_original_start', $metadata['graph_timezone_resolution']);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$eventId)
            ->assertOk()
            ->assertJsonPath('data.starts_at', '2026-06-10T17:30:00-03:00')
            ->assertJsonPath('data.ends_at', '2026-06-10T18:00:00-03:00')
            ->assertJsonPath('data.timezone', 'America/Sao_Paulo');
    }

    public function test_graph_sync_does_not_reinterpret_datetime_with_explicit_offset(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-offset-windows-timezone',
                etag: 'etag-graph-offset-windows-timezone',
                webLink: 'https://graph.example.test/events/graph-offset-windows-timezone',
                subject: 'Explicit offset Windows timezone',
                startsAt: '2026-04-30T20:00:00+00:00',
                endsAt: '2026-04-30T21:00:00+00:00',
                timezone: 'America/Sao_Paulo',
                graphStartTimezone: 'E. South America Standard Time',
                graphEndTimezone: 'E. South America Standard Time',
                timezoneResolution: 'windows_mapped_start',
                organizer: ['email' => 'organizer@example.test', 'name' => 'Organizer'],
            ),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-offset-windows-timezone')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();

        $this->assertSame('America/Sao_Paulo', $stored->timezone);
        $this->assertSame('2026-04-30T17:00:00-03:00', (new \DateTimeImmutable((string) $stored->starts_at, new \DateTimeZone('America/Sao_Paulo')))->format(DATE_ATOM));
        $this->assertSame('2026-04-30T18:00:00-03:00', (new \DateTimeImmutable((string) $stored->ends_at, new \DateTimeZone('America/Sao_Paulo')))->format(DATE_ATOM));
    }

    public function test_graph_sync_preserves_unknown_windows_timezone_metadata_and_uses_safe_fallback(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-unknown-windows-timezone',
                etag: 'etag-graph-unknown-windows-timezone',
                webLink: 'https://graph.example.test/events/graph-unknown-windows-timezone',
                subject: 'Unknown Windows timezone',
                startsAt: '2026-04-30T20:00:00',
                endsAt: '2026-04-30T21:00:00',
                timezone: 'UTC',
                graphStartTimezone: 'Unknown Corporate Time',
                graphEndTimezone: 'Unknown Corporate Time',
                timezoneResolution: 'fallback_unknown_timezone_utc',
                organizer: ['email' => 'organizer@example.test', 'name' => 'Organizer'],
            ),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-unknown-windows-timezone')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $metadata = $this->decodeJsonColumn($stored->metadata);

        $this->assertSame('UTC', $stored->timezone);
        $this->assertTrue($metadata['graph_timezone_unmapped']);
        $this->assertSame('Unknown Corporate Time', $metadata['graph_start_timezone']);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'graph_timezone_unmapped',
            'entity_id' => $eventId,
            'status' => 'completed',
        ]);
    }

    public function test_graph_read_request_configurations_apply_prefer_outlook_timezone(): void
    {
        config(['app.timezone' => 'America/Sao_Paulo']);
        $factory = new MicrosoftGraphCalendarRequestConfigurationFactory();
        $expected = 'outlook.timezone="America/Sao_Paulo"';

        $this->assertSame($expected, $factory->makeUserCalendarViewConfiguration('2026-04-01T00:00:00Z', '2026-04-30T23:59:59Z', 50)->headers['Prefer'] ?? null);
        $this->assertSame($expected, $factory->makeAccountCalendarViewConfiguration('2026-04-01T00:00:00Z', '2026-04-30T23:59:59Z', 50)->headers['Prefer'] ?? null);
        $this->assertSame($expected, $factory->makeUserCalendarDeltaConfiguration('2026-04-01T00:00:00Z', '2026-04-30T23:59:59Z', 50)->headers['Prefer'] ?? null);
        $this->assertSame($expected, $factory->makeAccountCalendarDeltaConfiguration('2026-04-01T00:00:00Z', '2026-04-30T23:59:59Z', 50)->headers['Prefer'] ?? null);
    }

    public function test_graph_delta_hydration_is_required_only_for_incomplete_active_events(): void
    {
        $complete = $this->graphEvent('graph-complete-delta', 'Complete Graph delta', [
            'organizer' => ['email' => 'organizer@example.test', 'name' => 'Organizer'],
        ]);
        $incomplete = new GraphEventResponse(
            providerEventId: 'graph-incomplete-delta',
            subject: 'Incomplete Graph delta',
            startsAt: null,
            endsAt: '2026-04-08T11:00:00-03:00',
        );
        $deleted = new GraphEventResponse(
            providerEventId: 'graph-deleted-delta',
            isDeleted: true,
        );
        $privateWithoutSubject = new GraphEventResponse(
            providerEventId: 'graph-private-delta',
            subject: null,
            startsAt: '2026-04-08T10:00:00-03:00',
            endsAt: '2026-04-08T11:00:00-03:00',
        );

        $this->assertFalse(MicrosoftGraphCalendarClient::requiresDeltaHydration($complete));
        $this->assertTrue(MicrosoftGraphCalendarClient::requiresDeltaHydration($incomplete));
        $this->assertFalse(MicrosoftGraphCalendarClient::requiresDeltaHydration($deleted));
        $this->assertTrue(MicrosoftGraphCalendarClient::requiresDeltaHydration($privateWithoutSubject));
    }

    public function test_graph_delta_missing_subject_is_repaired_by_get_event_payload(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-delta-needs-hydration',
                subject: null,
                startsAt: '2026-04-08T10:00:00-03:00',
                endsAt: '2026-04-08T11:00:00-03:00',
                timezone: 'UTC',
            ),
        ];
        $this->graphProvider->getEventResponses['graph-delta-needs-hydration'] = $this->graphEvent(
            'graph-delta-needs-hydration',
            'Hydrated Outlook title',
            [
                'organizer' => ['email' => 'organizer@example.test', 'name' => 'Organizer'],
                'attendees' => [['email' => 'attendee@example.test', 'name' => 'Attendee', 'type' => 'required']],
                'location' => ['display_name' => 'Hydrated Room'],
            ],
        );

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-delta-needs-hydration')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $this->assertSame(1, $this->graphProvider->getEventCalls);
        $this->assertSame('Hydrated Outlook title', $stored->title);
        $this->assertSame('organizer@example.test', $this->decodeJsonColumn($stored->organizer)['email']);
        $this->assertSame('attendee@example.test', $this->decodeJsonColumn($stored->attendees)[0]['email']);
        $this->assertSame('Hydrated Room', $this->decodeJsonColumn($stored->location)['display_name']);
    }

    public function test_graph_delta_private_event_stays_external_event_when_hydration_has_no_subject(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-private-hydrated-no-subject',
                subject: null,
                startsAt: '2026-04-08T10:00:00-03:00',
                endsAt: '2026-04-08T11:00:00-03:00',
            ),
        ];
        $this->graphProvider->getEventResponses['graph-private-hydrated-no-subject'] = new GraphEventResponse(
            providerEventId: 'graph-private-hydrated-no-subject',
            subject: null,
            startsAt: '2026-04-08T10:00:00-03:00',
            endsAt: '2026-04-08T11:00:00-03:00',
            sensitivity: 'private',
        );

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-private-hydrated-no-subject')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $metadata = $this->decodeJsonColumn($stored->metadata);
        $this->assertSame('External event', $stored->title);
        $this->assertTrue($metadata['graph_payload_limited']);
        $this->assertSame('missing_subject', $metadata['graph_payload_limited_reason']);
    }

    public function test_incremental_without_checkpoint_uses_initial_window_and_records_sync_telemetry(): void
    {
        config([
            'services.sync.initial_lookback_days' => 10,
            'services.sync.initial_lookahead_days' => 20,
        ]);
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-windowed-initial', 'Windowed initial delta'),
        ];
        $this->graphProvider->deltaHydrationGetCount = 0;

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $request = $this->graphProvider->deltaRequests[0] ?? null;
        $this->assertNotNull($request);
        $this->assertSame(now()->subDays(10)->toDateString(), substr((string) $request->startDateTime, 0, 10));
        $this->assertSame(now()->addDays(20)->toDateString(), substr((string) $request->endDateTime, 0, 10));
        $this->assertNull($request->checkpointToken);

        $checkpointMetadata = DB::table('sync_checkpoints')
            ->where('calendar_account_id', $accountId)
            ->value('metadata');
        $metadata = $this->decodeJsonColumn($checkpointMetadata);
        $this->assertTrue($metadata['initial_window_applied']);
        $this->assertSame(1, $metadata['pages_processed']);
        $this->assertSame(1, $metadata['delta_items_seen']);
        $this->assertSame(0, $metadata['hydration_gets']);

        $audit = DB::table('audit_logs')
            ->where('operation_type', 'sync_incremental_account')
            ->where('entity_id', $accountId)
            ->where('status', 'completed')
            ->latest('created_at')
            ->first();
        $this->assertNotNull($audit);
        $this->assertNotNull($audit->duration_ms);
        $this->assertSame(0, $this->decodeJsonColumn($audit->metadata)['hydration_gets']);
    }

    public function test_incremental_saves_partial_checkpoint_after_processed_page(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaPages = [
            new GraphDeltaEventsResponse(
                items: [$this->graphEvent('graph-partial-page', 'Partial page event')],
                nextToken: 'https://graph.example.test/delta?page=2',
                deltaToken: null,
                rawItemCount: 1,
                hydrationGetCount: 0,
            ),
            new GraphDeltaEventsResponse(
                items: [],
                nextToken: null,
                deltaToken: 'delta-final-token',
                rawItemCount: 0,
                hydrationGetCount: 0,
            ),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $this->assertSame('delta-final-token', DB::table('sync_checkpoints')->where('calendar_account_id', $accountId)->value('checkpoint_token'));
        $this->assertCount(2, $this->graphProvider->deltaRequests);
        $this->assertSame('https://graph.example.test/delta?page=2', $this->graphProvider->deltaRequests[1]->checkpointToken);
    }

    public function test_rate_limit_failure_records_actionable_sync_context(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->throwRateLimit = true;

        try {
            $this->app->make(CalendarAccountGraphSyncExecutionService::class)
                ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

            $this->fail('Expected GraphRateLimitException.');
        } catch (GraphRateLimitException $exception) {
            $this->assertSame('GRAPH_RATE_LIMITED', $exception->errorCode);
        }

        $audit = DB::table('audit_logs')
            ->where('operation_type', 'sync_incremental_account')
            ->where('entity_id', $accountId)
            ->where('status', 'failed')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($audit);
        $this->assertNotNull($audit->duration_ms);
        $this->assertSame('GRAPH_RATE_LIMITED', $audit->error_code);
        $metadata = $this->decodeJsonColumn($audit->metadata);
        $this->assertTrue($metadata['initial_window_applied']);
        $this->assertSame(0, $metadata['pages_processed']);
        $this->assertSame(0, $metadata['hydration_gets']);
    }

    public function test_graph_delta_recurrence_payload_is_normalized_to_internal_snake_case(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:delta-recurrence');
        $this->linkEventToGraph($event['id'], 'graph-delta-recurrence');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->app->make(MicrosoftGraphEventMapper::class)->fromGraphPayload([
                'id' => 'graph-delta-recurrence',
                'changeKey' => 'etag-graph-delta-recurrence',
                'webLink' => 'https://graph.example.test/events/graph-delta-recurrence',
                'subject' => 'Graph recurrence wins',
                'body' => [
                    'content' => 'Graph body',
                    'contentType' => 'text',
                ],
                'start' => [
                    'dateTime' => '2026-05-10T13:00:00-03:00',
                    'timeZone' => 'America/Sao_Paulo',
                ],
                'end' => [
                    'dateTime' => '2026-05-10T14:00:00-03:00',
                    'timeZone' => 'America/Sao_Paulo',
                ],
                'isAllDay' => false,
                'categories' => ['Calendar Global'],
                'recurrence' => [
                    'pattern' => [
                        'type' => 'absoluteMonthly',
                        'interval' => 1,
                        'dayOfMonth' => 10,
                    ],
                    'range' => [
                        'type' => 'endDate',
                        'startDate' => '2026-05-10',
                        'endDate' => '2026-08-10',
                        'recurrenceTimeZone' => 'America/Sao_Paulo',
                    ],
                ],
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $storedRecurrence = $this->storedRecurrence('calendar_events', 'id', $event['id']);
        $this->assertSame('absolute_monthly', $storedRecurrence['pattern']['type']);
        $this->assertSame(10, $storedRecurrence['pattern']['day_of_month']);
        $this->assertSame('end_date', $storedRecurrence['range']['type']);
        $this->assertSame('America/Sao_Paulo', $storedRecurrence['range']['recurrence_time_zone']);
        $this->assertArrayNotHasKey('dayOfMonth', $storedRecurrence['pattern']);
        $this->assertArrayNotHasKey('endDate', $storedRecurrence['range']);

        $readModelRecurrence = $this->storedRecurrence('calendar_event_read_models', 'calendar_event_id', $event['id']);
        $this->assertSame($storedRecurrence, $readModelRecurrence);
    }

    public function test_graph_delta_payload_normalizes_complex_graph_fields_to_internal_contract(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:delta-complex-fields');
        $this->linkEventToGraph($event['id'], 'graph-delta-complex-fields');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->app->make(MicrosoftGraphEventMapper::class)->fromGraphPayload([
                'id' => 'graph-delta-complex-fields',
                'changeKey' => 'etag-graph-delta-complex-fields',
                'webLink' => 'https://graph.example.test/events/graph-delta-complex-fields',
                'subject' => 'Graph complex fields win',
                'body' => [
                    'content' => 'Graph body',
                    'contentType' => 'html',
                ],
                'start' => [
                    'dateTime' => '2026-05-10T13:00:00-03:00',
                    'timeZone' => 'America/Sao_Paulo',
                ],
                'end' => [
                    'dateTime' => '2026-05-10T14:00:00-03:00',
                    'timeZone' => 'America/Sao_Paulo',
                ],
                'isAllDay' => false,
                'categories' => ['Calendar Global'],
                'location' => [
                    'displayName' => 'Graph Room',
                    'address' => [
                        'street' => 'Graph Street',
                        'city' => 'Sao Paulo',
                        'postalCode' => '01000-000',
                        'countryOrRegion' => 'Brazil',
                    ],
                ],
                'locations' => [
                    ['displayName' => 'Graph Room'],
                    ['displayName' => 'Graph Teams'],
                ],
                'attendees' => [
                    [
                        'emailAddress' => [
                            'address' => 'graph.required@example.test',
                            'name' => 'Graph Required',
                        ],
                        'type' => 'required',
                    ],
                    [
                        'emailAddress' => [
                            'address' => 'graph.optional@example.test',
                            'name' => 'Graph Optional',
                        ],
                        'type' => 'optional',
                    ],
                ],
                'organizer' => [
                    'emailAddress' => [
                        'address' => 'graph.organizer@example.test',
                        'name' => 'Graph Organizer',
                    ],
                ],
                'isOrganizer' => false,
                'responseStatus' => [
                    'response' => 'tentativelyAccepted',
                    'time' => '2026-05-01T10:00:00Z',
                ],
                'isOnlineMeeting' => true,
                'onlineMeetingProvider' => 'teamsForBusiness',
                'onlineMeeting' => [
                    'joinUrl' => 'https://teams.example.test/graph-join',
                ],
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $stored = DB::table('calendar_events')->where('id', $event['id'])->first();
        $readModel = DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->first();

        $this->assertSame('agenda-global:delta-complex-fields', $stored->external_reference);
        $this->assertSame('Graph Room', $this->decodeJsonColumn($stored->location)['display_name']);
        $this->assertSame('01000-000', $this->decodeJsonColumn($stored->location)['address']['postal_code']);
        $this->assertSame('Graph Teams', $this->decodeJsonColumn($stored->locations)[1]['display_name']);
        $this->assertSame('graph.optional@example.test', $this->decodeJsonColumn($stored->attendees)[1]['email']);
        $this->assertSame('graph.organizer@example.test', $this->decodeJsonColumn($stored->organizer)['email']);
        $this->assertFalse((bool) $stored->is_organizer);
        $this->assertSame('tentativelyAccepted', $this->decodeJsonColumn($stored->response_status)['response']);
        $this->assertTrue((bool) $stored->is_online_meeting);
        $this->assertSame('teams_for_business', $stored->online_meeting_provider);
        $this->assertSame('https://teams.example.test/graph-join', $this->decodeJsonColumn($stored->online_meeting)['join_url']);

        $this->assertSame('Graph Room', $this->decodeJsonColumn($readModel->location)['display_name']);
        $this->assertSame('Graph Teams', $this->decodeJsonColumn($readModel->locations)[1]['display_name']);
        $this->assertSame('graph.required@example.test', $this->decodeJsonColumn($readModel->attendees)[0]['email']);
        $this->assertSame('graph.organizer@example.test', $this->decodeJsonColumn($readModel->organizer)['email']);
        $this->assertFalse((bool) $readModel->is_organizer);
        $this->assertSame('tentativelyAccepted', $this->decodeJsonColumn($readModel->response_status)['response']);
        $this->assertTrue((bool) $readModel->is_online_meeting);
        $this->assertSame('teams_for_business', $readModel->online_meeting_provider);
        $this->assertSame('https://teams.example.test/graph-join', $this->decodeJsonColumn($readModel->online_meeting)['join_url']);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-delta-complex-fields',
            'link_status' => 'updated',
        ]);
    }

    public function test_graph_delta_with_existing_calendar_global_link_overwrites_local_calendar_state(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:graph-authority');
        $this->linkEventToGraph($event['id'], 'graph-authority-linked');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-authority-linked', 'Outlook title wins', [
                'body' => 'Outlook description wins',
                'startsAt' => '2026-05-10T13:00:00-03:00',
                'endsAt' => '2026-05-10T14:30:00-03:00',
                'timezone' => 'America/Sao_Paulo',
                'isAllDay' => false,
                'location' => [
                    'display_name' => 'Outlook Room',
                    'address' => ['city' => 'Sao Paulo'],
                ],
                'locations' => [
                    ['display_name' => 'Outlook Room'],
                    ['display_name' => 'Teams'],
                ],
                'attendees' => [
                    ['email' => 'changed.required@example.test', 'name' => 'Changed Required', 'type' => 'required'],
                    ['email' => 'changed.optional@example.test', 'name' => 'Changed Optional', 'type' => 'optional'],
                ],
                'recurrence' => [
                    'pattern' => [
                        'type' => 'weekly',
                        'interval' => 1,
                        'days_of_week' => ['monday'],
                    ],
                    'range' => [
                        'type' => 'endDate',
                        'start_date' => '2026-05-10',
                        'end_date' => '2026-06-10',
                    ],
                ],
                'responseStatus' => [
                    'response' => 'accepted',
                    'time' => '2026-05-01T10:00:00Z',
                ],
                'organizer' => [
                    'email' => 'organizer@example.test',
                    'name' => 'Organizer',
                ],
                'isOrganizer' => false,
                'isOnlineMeeting' => true,
                'onlineMeetingProvider' => 'teams_for_business',
                'onlineMeeting' => [
                    'join_url' => 'https://teams.example.test/join',
                ],
                'showAs' => 'tentative',
                'importance' => 'high',
                'sensitivity' => 'normal',
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $stored = DB::table('calendar_events')->where('id', $event['id'])->first();
        $this->assertSame('external_source', $stored->authority);
        $this->assertSame('calendar_global', $stored->source_system);
        $this->assertSame('agenda-global:graph-authority', $stored->external_reference);
        $this->assertSame('Outlook title wins', $stored->title);
        $this->assertSame('Outlook description wins', $stored->description);
        $this->assertSame('America/Sao_Paulo', $stored->timezone);
        $this->assertFalse((bool) $stored->is_all_day);
        $this->assertSame('Outlook Room', $this->decodeJsonColumn($stored->location)['display_name']);
        $this->assertSame('changed.required@example.test', $this->decodeJsonColumn($stored->attendees)[0]['email']);

        $this->assertSame('tentative', $stored->show_as);
        $this->assertSame('Outlook Room', $this->decodeJsonColumn($stored->locations)[0]['display_name']);
        $this->assertSame('weekly', $this->decodeJsonColumn($stored->recurrence)['pattern']['type']);
        $this->assertSame('accepted', $this->decodeJsonColumn($stored->response_status)['response']);
        $this->assertSame('organizer@example.test', $this->decodeJsonColumn($stored->organizer)['email']);
        $this->assertFalse((bool) $stored->is_organizer);
        $this->assertTrue((bool) $stored->is_online_meeting);
        $this->assertSame('https://teams.example.test/join', $this->decodeJsonColumn($stored->online_meeting)['join_url']);

        $readModel = DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->first();
        $this->assertSame('graph-authority-linked', $readModel->provider_event_id);
        $this->assertSame('Outlook title wins', $readModel->title);
        $this->assertSame('Outlook Room', $this->decodeJsonColumn($readModel->location)['display_name']);
        $this->assertSame('changed.optional@example.test', $this->decodeJsonColumn($readModel->attendees)[1]['email']);
        $this->assertSame('weekly', $this->decodeJsonColumn($readModel->recurrence)['pattern']['type']);
        $this->assertSame('accepted', $this->decodeJsonColumn($readModel->response_status)['response']);
        $this->assertSame('organizer@example.test', $this->decodeJsonColumn($readModel->organizer)['email']);
        $this->assertFalse((bool) $readModel->is_organizer);

        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-authority-linked',
            'link_status' => 'updated',
        ]);
    }

    public function test_graph_delta_updates_linked_event_without_legacy_type_dependency(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:source-authority');
        DB::table('calendar_events')->where('id', $event['id'])->update([
            'authority' => 'external_source',
            'title' => 'Local personal title',
            'updated_at' => now(),
        ]);
        DB::table('calendar_event_read_models')->where('calendar_event_id', $event['id'])->update([
            'authority' => 'external_source',
            'title' => 'Local personal title',
            'updated_at' => now(),
        ]);
        $this->linkEventToGraph($event['id'], 'graph-source-authority');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-source-authority', 'Graph wins by source system'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'source_system' => 'calendar_global',
            'authority' => 'external_source',
            'title' => 'Graph wins by source system',
            'external_reference' => 'agenda-global:source-authority',
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'source_system' => 'calendar_global',
            'authority' => 'external_source',
            'title' => 'Graph wins by source system',
            'provider_event_id' => 'graph-source-authority',
        ]);
    }

    public function test_graph_delta_updates_other_source_event_without_legacy_type_dependency(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('other-system:calendar-global-event-type');
        DB::table('calendar_events')->where('id', $event['id'])->update([
            'source_system' => 'other_system',
            'authority' => 'internal_optional_publication',
            'title' => 'Non Calendar Global local title',
            'updated_at' => now(),
        ]);
        $this->linkEventToGraph($event['id'], 'graph-event-type-only');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-event-type-only', 'Graph wins without event type'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'source_system' => 'other_system',
            'authority' => 'internal_optional_publication',
            'title' => 'Graph wins without event type',
        ]);
    }

    public function test_graph_delta_deleted_event_marks_linked_calendar_global_source_event_deleted_locally(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:graph-deleted');
        $this->linkEventToGraph($event['id'], 'graph-deleted-linked');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-deleted-linked', 'Deleted in Outlook', [
                'isDeleted' => true,
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $this->assertSoftDeleted('calendar_events', [
            'id' => $event['id'],
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-deleted-linked',
            'link_status' => 'deleted',
        ]);
        $this->assertNotNull(DB::table('calendar_event_read_models')
            ->where('calendar_event_id', $event['id'])
            ->value('deleted_at'));
    }

    public function test_graph_delta_updates_home_office_source_event_without_legacy_type_dependency(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('home-office:graph-authority-guard');
        DB::table('calendar_events')->where('id', $event['id'])->update([
            'authority' => 'internal_system',
            'source_system' => 'home_office',
            'title' => 'Home Office local authority',
            'updated_at' => now(),
        ]);
        $this->linkEventToGraph($event['id'], 'graph-home-office-linked');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-home-office-linked', 'Graph must not win for Home Office', [
                'categories' => ['Home Office'],
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'source_system' => 'home_office',
            'title' => 'Graph must not win for Home Office',
        ]);
    }

    public function test_graph_delta_without_link_creates_new_canonical_only_when_no_safe_match_exists(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-new-delta', 'New Graph event'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')
            ->where('provider', 'microsoft_graph')
            ->where('provider_event_id', 'graph-new-delta')
            ->value('calendar_event_id');

        $this->assertNotNull($eventId);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'source_system' => 'microsoft_graph',
            'external_reference' => 'graph-new-delta',
            'title' => 'New Graph event',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJob->id,
            'status' => 'completed',
            'processed_count' => 1,
        ]);
    }

    public function test_graph_delta_without_link_imports_outlook_created_event_with_complete_payload(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->app->make(MicrosoftGraphEventMapper::class)->fromGraphPayload([
                'id' => 'graph-outlook-complete',
                '@odata.etag' => 'W/"etag-from-odata"',
                'webLink' => 'https://outlook.office.test/calendar/item/graph-outlook-complete',
                'subject' => 'Real Outlook subject',
                'body' => [
                    'content' => '<p>Real Outlook body</p>',
                    'contentType' => 'html',
                ],
                'start' => [
                    'dateTime' => '2026-05-12T09:00:00',
                    'timeZone' => 'UTC',
                ],
                'end' => [
                    'dateTime' => '2026-05-12T10:00:00',
                    'timeZone' => 'UTC',
                ],
                'originalStartTimeZone' => 'America/Sao_Paulo',
                'originalEndTimeZone' => 'America/Sao_Paulo',
                'isAllDay' => false,
                'showAs' => 'busy',
                'sensitivity' => 'normal',
                'importance' => 'high',
                'location' => [
                    'displayName' => 'Outlook Room',
                    'address' => [
                        'city' => 'Sao Paulo',
                        'postalCode' => '01310-000',
                        'countryOrRegion' => 'Brazil',
                    ],
                ],
                'locations' => [
                    ['displayName' => 'Outlook Room'],
                    ['displayName' => 'Microsoft Teams Meeting'],
                ],
                'attendees' => [
                    [
                        'emailAddress' => [
                            'address' => 'attendee@example.test',
                            'name' => 'Attendee One',
                        ],
                        'type' => 'required',
                    ],
                ],
                'organizer' => [
                    'emailAddress' => [
                        'address' => 'organizer@example.test',
                        'name' => 'Organizer One',
                    ],
                ],
                'isOrganizer' => true,
                'responseStatus' => [
                    'response' => 'accepted',
                    'time' => '2026-05-01T10:00:00Z',
                ],
                'isOnlineMeeting' => true,
                'onlineMeetingProvider' => 'teamsForBusiness',
                'onlineMeeting' => [
                    'joinUrl' => 'https://teams.example.test/complete-join',
                ],
                'recurrence' => [
                    'pattern' => [
                        'type' => 'weekly',
                        'interval' => 1,
                        'daysOfWeek' => ['tuesday'],
                    ],
                    'range' => [
                        'type' => 'endDate',
                        'startDate' => '2026-05-12',
                        'endDate' => '2026-06-12',
                        'recurrenceTimeZone' => 'America/Sao_Paulo',
                    ],
                ],
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')
            ->where('provider', 'microsoft_graph')
            ->where('provider_event_id', 'graph-outlook-complete')
            ->value('calendar_event_id');

        $this->assertNotNull($eventId);

        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $readModel = DB::table('calendar_event_read_models')->where('calendar_event_id', $eventId)->first();

        $this->assertSame('microsoft_graph', $stored->source_system);
        $this->assertSame('external_source', $stored->authority);
        $this->assertSame('Real Outlook subject', $stored->title);
        $this->assertSame('<p>Real Outlook body</p>', $stored->description);
        $this->assertSame('html', $stored->description_format);
        $this->assertSame('America/Sao_Paulo', $stored->timezone);
        $this->assertSame('Outlook Room', $this->decodeJsonColumn($stored->location)['display_name']);
        $this->assertSame('Microsoft Teams Meeting', $this->decodeJsonColumn($stored->locations)[1]['display_name']);
        $this->assertSame('attendee@example.test', $this->decodeJsonColumn($stored->attendees)[0]['email']);
        $this->assertSame('organizer@example.test', $this->decodeJsonColumn($stored->organizer)['email']);
        $this->assertTrue((bool) $stored->is_organizer);
        $this->assertSame('accepted', $this->decodeJsonColumn($stored->response_status)['response']);
        $this->assertSame('high', $stored->importance);
        $this->assertSame('normal', $stored->sensitivity);
        $this->assertSame('busy', $stored->show_as);
        $this->assertTrue((bool) $stored->is_online_meeting);
        $this->assertSame('teams_for_business', $stored->online_meeting_provider);
        $this->assertSame('https://teams.example.test/complete-join', $this->decodeJsonColumn($stored->online_meeting)['join_url']);
        $this->assertSame('weekly', $this->decodeJsonColumn($stored->recurrence)['pattern']['type']);
        $this->assertSame('Real Outlook subject', $readModel->title);
        $this->assertSame('attendee@example.test', $this->decodeJsonColumn($readModel->attendees)[0]['email']);
        $this->assertSame('W/"etag-from-odata"', $this->decodeJsonColumn($stored->metadata)['provider_etag']);
        $this->assertSame('graph-outlook-complete', $stored->external_reference);
    }

    public function test_graph_delta_without_subject_uses_external_event_fallback_only_when_graph_omits_subject(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->app->make(MicrosoftGraphEventMapper::class)->fromGraphPayload([
                'id' => 'graph-private-no-subject',
                'changeKey' => 'etag-private',
                'subject' => null,
                'start' => [
                    'dateTime' => '2026-05-12T09:00:00',
                    'timeZone' => 'UTC',
                ],
                'end' => [
                    'dateTime' => '2026-05-12T10:00:00',
                    'timeZone' => 'UTC',
                ],
                'sensitivity' => 'private',
            ]),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')
            ->where('provider_event_id', 'graph-private-no-subject')
            ->value('calendar_event_id');

        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'title' => 'External event',
            'sensitivity' => 'private',
        ]);
    }

    public function test_rehydrate_incomplete_events_dry_run_does_not_change_database(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-rehydrate-dry-run',
                subject: null,
                startsAt: '2026-04-28T10:00:00-03:00',
                endsAt: '2026-04-28T11:00:00-03:00',
            ),
        ];
        $this->graphProvider->getEventResponses['graph-rehydrate-dry-run'] = new GraphEventResponse(
            providerEventId: 'graph-rehydrate-dry-run',
            subject: null,
            startsAt: '2026-04-28T10:00:00-03:00',
            endsAt: '2026-04-28T11:00:00-03:00',
        );
        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');
        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-rehydrate-dry-run')->value('calendar_event_id');
        $this->graphProvider->getEventResponses['graph-rehydrate-dry-run'] = $this->graphEvent('graph-rehydrate-dry-run', 'Dry run title');

        Artisan::call('graph:rehydrate-incomplete-events', [
            '--calendar-account-id' => $accountId,
            '--from' => '2026-04-28',
            '--to' => '2026-04-29',
            '--dry-run' => true,
        ]);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'title' => 'External event',
        ]);
        $this->assertStringContainsString('"changed": 1', Artisan::output());
    }

    public function test_rehydrate_incomplete_events_apply_updates_event_and_read_model_without_duplicate_links(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            new GraphEventResponse(
                providerEventId: 'graph-rehydrate-apply',
                subject: null,
                startsAt: '2026-04-28T10:00:00-03:00',
                endsAt: '2026-04-28T11:00:00-03:00',
            ),
        ];
        $this->graphProvider->getEventResponses['graph-rehydrate-apply'] = new GraphEventResponse(
            providerEventId: 'graph-rehydrate-apply',
            subject: null,
            startsAt: '2026-04-28T10:00:00-03:00',
            endsAt: '2026-04-28T11:00:00-03:00',
        );
        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');
        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-rehydrate-apply')->value('calendar_event_id');
        $this->graphProvider->getEventResponses['graph-rehydrate-apply'] = $this->graphEvent('graph-rehydrate-apply', 'Applied rehydrated title');

        Artisan::call('graph:rehydrate-incomplete-events', [
            '--calendar-account-id' => $accountId,
            '--from' => '2026-04-28',
            '--to' => '2026-04-29',
            '--apply' => true,
        ]);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'title' => 'Applied rehydrated title',
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $eventId,
            'title' => 'Applied rehydrated title',
        ]);
        $this->assertSame(1, DB::table('event_links')->where('provider_event_id', 'graph-rehydrate-apply')->count());
    }

    public function test_rehydrate_include_complete_repairs_graph_event_time_drift(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-complete-time-drift', 'Complete event', [
                'startsAt' => '2026-07-08T11:30:00-03:00',
                'endsAt' => '2026-07-08T13:30:00-03:00',
            ]),
        ];
        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $syncJob->id, 'calendar_global');
        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-complete-time-drift')->value('calendar_event_id');
        $this->graphProvider->getEventResponses['graph-complete-time-drift'] = $this->graphEvent('graph-complete-time-drift', 'Complete event', [
            'startsAt' => '2026-07-08T08:30:00-03:00',
            'endsAt' => '2026-07-08T10:30:00-03:00',
        ]);

        Artisan::call('graph:rehydrate-incomplete-events', [
            '--calendar-account-id' => $accountId,
            '--from' => '2026-07-08',
            '--to' => '2026-07-09',
            '--apply' => true,
            '--include-complete' => true,
        ]);

        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $readModel = DB::table('calendar_event_read_models')->where('calendar_event_id', $eventId)->first();

        $this->assertSame('2026-07-08T08:30:00-03:00', (new \DateTimeImmutable((string) $stored->starts_at))->format(DATE_ATOM));
        $this->assertSame('2026-07-08T08:30:00-03:00', (new \DateTimeImmutable((string) $readModel->starts_at))->format(DATE_ATOM));
        $this->assertStringContainsString('"changed": 1', Artisan::output());
    }

    public function test_range_sync_preserves_event_links_and_does_not_duplicate_events(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('agenda-global:range-existing-link');
        $this->linkEventToGraph($event['id'], 'graph-range-existing-link');
        $syncJob = $this->createSyncJobForAccount('sync_range_account', $event['calendar_account_id'], [
            'calendar_account_id' => $event['calendar_account_id'],
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->graphProvider->rangeItems = [
            $this->graphEvent('graph-range-existing-link', 'Range title from Graph'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeRange(
                calendarAccountId: $event['calendar_account_id'],
                syncJobId: $syncJob->id,
                sourceSystem: 'calendar_global',
                startsAt: '2026-04-01T00:00:00-03:00',
                endsAt: '2026-04-30T23:59:59-03:00',
            );

        $this->assertSame(1, DB::table('event_links')->where('provider_event_id', 'graph-range-existing-link')->count());
        $this->assertDatabaseCount('calendar_events', 1);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'title' => 'Range title from Graph',
            'external_reference' => 'agenda-global:range-existing-link',
        ]);
        $this->assertDatabaseHas('calendar_event_read_models', [
            'calendar_event_id' => $event['id'],
            'title' => 'Range title from Graph',
            'provider_event_id' => 'graph-range-existing-link',
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJob->id,
            'job_type' => 'sync_range_account',
            'status' => 'completed',
            'processed_count' => 1,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'sync_range_account',
            'entity_id' => $event['calendar_account_id'],
            'status' => 'completed',
        ]);
    }

    public function test_range_sync_reuses_provider_link_when_previous_graph_event_was_soft_deleted(): void
    {
        Queue::fake();
        $accountId = $this->createCalendarAccount();
        $deletedEventId = (string) Str::uuid();
        DB::table('calendar_events')->insert([
            'id' => $deletedEventId,
            'calendar_account_id' => $accountId,
            'owner_email' => 'owner@example.test',
            'authority' => 'microsoft_graph',
            'source_system' => 'microsoft_graph',
            'external_reference' => 'graph-range-soft-deleted',
            'title' => 'Old deleted Outlook title',
            'description' => null,
            'starts_at' => '2026-04-08 10:00:00',
            'ends_at' => '2026-04-08 11:00:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'location' => json_encode([]),
            'attendees' => json_encode([]),
            'organizer' => null,
            'response_status' => null,
            'recurrence' => null,
            'online_meeting' => null,
            'metadata' => json_encode([]),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->linkEventToGraph($deletedEventId, 'graph-range-soft-deleted', 'deleted');
        DB::table('calendar_events')->where('id', $deletedEventId)->update([
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);

        $syncJob = $this->createSyncJobForAccount('sync_range_account', $accountId, [
            'calendar_account_id' => $accountId,
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->graphProvider->rangeItems = [
            $this->graphEvent('graph-range-soft-deleted', 'Reimported Outlook title'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeRange(
                calendarAccountId: $accountId,
                syncJobId: $syncJob->id,
                sourceSystem: 'calendar_global',
                startsAt: '2026-04-01T00:00:00-03:00',
                endsAt: '2026-04-30T23:59:59-03:00',
            );

        $this->assertSame(1, DB::table('event_links')->where('provider_event_id', 'graph-range-soft-deleted')->count());
        $newEventId = DB::table('event_links')->where('provider_event_id', 'graph-range-soft-deleted')->value('calendar_event_id');
        $this->assertNotSame($deletedEventId, $newEventId);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $newEventId,
            'title' => 'Reimported Outlook title',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('sync_jobs', [
            'id' => $syncJob->id,
            'job_type' => 'sync_range_account',
            'status' => 'completed',
            'processed_count' => 1,
        ]);
    }

    public function test_range_sync_reuses_active_graph_event_without_link_instead_of_creating_duplicate(): void
    {
        Queue::fake();
        $accountId = $this->createCalendarAccount();
        $orphanEventId = (string) Str::uuid();
        DB::table('calendar_events')->insert([
            'id' => $orphanEventId,
            'calendar_account_id' => $accountId,
            'owner_email' => 'owner@example.test',
            'authority' => 'microsoft_graph',
            'source_system' => 'microsoft_graph',
            'external_reference' => 'graph-range-orphan',
            'title' => 'Orphan Outlook title',
            'description' => null,
            'starts_at' => '2026-04-08 10:00:00',
            'ends_at' => '2026-04-08 11:00:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'location' => json_encode([]),
            'attendees' => json_encode([]),
            'organizer' => null,
            'response_status' => null,
            'recurrence' => null,
            'online_meeting' => null,
            'metadata' => json_encode([]),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $syncJob = $this->createSyncJobForAccount('sync_range_account', $accountId, [
            'calendar_account_id' => $accountId,
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->graphProvider->rangeItems = [
            $this->graphEvent('graph-range-orphan', 'Graph title after retry'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeRange(
                calendarAccountId: $accountId,
                syncJobId: $syncJob->id,
                sourceSystem: 'calendar_global',
                startsAt: '2026-04-01T00:00:00-03:00',
                endsAt: '2026-04-30T23:59:59-03:00',
            );

        $this->assertDatabaseCount('calendar_events', 1);
        $this->assertSame(1, DB::table('event_links')->where('provider_event_id', 'graph-range-orphan')->count());
        $this->assertDatabaseHas('calendar_events', [
            'id' => $orphanEventId,
            'title' => 'Graph title after retry',
            'external_reference' => 'graph-range-orphan',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $orphanEventId,
            'provider' => 'microsoft_graph',
            'provider_event_id' => 'graph-range-orphan',
            'link_status' => 'updated',
        ]);
    }

    public function test_range_sync_rolls_back_created_event_when_event_link_upsert_fails(): void
    {
        Queue::fake();
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_range_account', $accountId, [
            'calendar_account_id' => $accountId,
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->graphProvider->rangeItems = [
            $this->graphEvent('graph-link-upsert-fails', 'Should not be orphaned'),
        ];

        $this->app->bind(EventLinkRepositoryInterface::class, fn (): EventLinkRepositoryInterface => new class implements EventLinkRepositoryInterface {
            public function findByEventAndProvider(string $calendarEventId, string $provider): ?EventLink
            {
                return null;
            }

            public function findByProviderEventId(string $provider, string $providerEventId): ?EventLink
            {
                return null;
            }

            public function findByEventIdsAndProvider(array $calendarEventIds, string $provider): array
            {
                return [];
            }

            public function upsert(
                string $calendarEventId,
                string $provider,
                string $providerEventId,
                string $linkStatus,
                ?string $lastSyncedAt = null,
            ): EventLink {
                throw new RuntimeException('Simulated event link failure.');
            }
        });

        try {
            $this->app->make(CalendarAccountGraphSyncExecutionService::class)
                ->executeRange(
                    calendarAccountId: $accountId,
                    syncJobId: $syncJob->id,
                    sourceSystem: 'calendar_global',
                    startsAt: '2026-04-01T00:00:00-03:00',
                    endsAt: '2026-04-30T23:59:59-03:00',
                );

            $this->fail('Expected event link upsert failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated event link failure.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('calendar_events', [
            'external_reference' => 'graph-link-upsert-fails',
        ]);
        $this->assertDatabaseMissing('calendar_event_read_models', [
            'provider_event_id' => 'graph-link-upsert-fails',
        ]);
    }

    public function test_range_sync_hydrates_incomplete_graph_payload_before_saving(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_range_account', $accountId, [
            'calendar_account_id' => $accountId,
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->graphProvider->rangeItems = [
            new GraphEventResponse(
                providerEventId: 'graph-range-needs-hydration',
                subject: null,
                startsAt: '2026-04-08T10:00:00-03:00',
                endsAt: '2026-04-08T11:00:00-03:00',
                timezone: 'UTC',
            ),
        ];
        $this->graphProvider->getEventResponses['graph-range-needs-hydration'] = $this->graphEvent(
            'graph-range-needs-hydration',
            'Hydrated range title',
            [
                'organizer' => ['email' => 'organizer@example.test', 'name' => 'Organizer'],
                'attendees' => [['email' => 'attendee@example.test', 'name' => 'Attendee', 'type' => 'required']],
                'location' => ['display_name' => 'Range Room'],
            ],
        );

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeRange(
                calendarAccountId: $accountId,
                syncJobId: $syncJob->id,
                sourceSystem: 'calendar_global',
                startsAt: '2026-04-01T00:00:00-03:00',
                endsAt: '2026-04-30T23:59:59-03:00',
            );

        $eventId = DB::table('event_links')->where('provider_event_id', 'graph-range-needs-hydration')->value('calendar_event_id');
        $stored = DB::table('calendar_events')->where('id', $eventId)->first();
        $this->assertSame(1, $this->graphProvider->getEventCalls);
        $this->assertSame('Hydrated range title', $stored->title);
        $this->assertSame('organizer@example.test', $this->decodeJsonColumn($stored->organizer)['email']);
        $this->assertSame('attendee@example.test', $this->decodeJsonColumn($stored->attendees)[0]['email']);
        $this->assertSame('Range Room', $this->decodeJsonColumn($stored->location)['display_name']);
    }

    public function test_range_sync_records_rate_limit_failure_with_context(): void
    {
        $accountId = $this->createCalendarAccount();
        $syncJob = $this->createSyncJobForAccount('sync_range_account', $accountId, [
            'calendar_account_id' => $accountId,
            'starts_at' => '2026-04-01T00:00:00-03:00',
            'ends_at' => '2026-04-30T23:59:59-03:00',
        ]);
        $this->graphProvider->throwRateLimit = true;

        try {
            $this->app->make(CalendarAccountGraphSyncExecutionService::class)
                ->executeRange(
                    calendarAccountId: $accountId,
                    syncJobId: $syncJob->id,
                    sourceSystem: 'calendar_global',
                    startsAt: '2026-04-01T00:00:00-03:00',
                    endsAt: '2026-04-30T23:59:59-03:00',
                );

            $this->fail('Expected GraphRateLimitException.');
        } catch (GraphRateLimitException $exception) {
            $this->assertSame('GRAPH_RATE_LIMITED', $exception->errorCode);
        }

        $audit = DB::table('audit_logs')
            ->where('operation_type', 'sync_range_account')
            ->where('entity_id', $accountId)
            ->where('status', 'failed')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('GRAPH_RATE_LIMITED', $audit->error_code);
        $metadata = $this->decodeJsonColumn($audit->metadata);
        $this->assertSame('2026-04-01T00:00:00-03:00', $metadata['range_start']);
        $this->assertSame('2026-04-30T23:59:59-03:00', $metadata['range_end']);
        $this->assertFalse($metadata['checkpoint_advanced']);
    }

    public function test_graph_delta_without_link_reuses_provider_event_link_on_later_sync(): void
    {
        $accountId = $this->createCalendarAccount();
        $firstSyncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-repeat-outlook', 'Original Outlook title'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $firstSyncJob->id, 'calendar_global');

        $eventId = DB::table('event_links')
            ->where('provider_event_id', 'graph-repeat-outlook')
            ->value('calendar_event_id');

        $secondSyncJob = $this->createSyncJobForAccount('sync_incremental_account', $accountId);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-repeat-outlook', 'Updated Outlook title'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($accountId, $secondSyncJob->id, 'calendar_global');

        $this->assertSame(1, DB::table('event_links')->where('provider_event_id', 'graph-repeat-outlook')->count());
        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'title' => 'Updated Outlook title',
        ]);
    }

    public function test_graph_delta_without_link_and_ambiguous_external_reference_does_not_create_new_canonical(): void
    {
        Queue::fake();
        $event = $this->createCalendarGlobalEvent('graph-ambiguous');
        $syncJob = $this->createSyncJob('sync_incremental_account', $event);
        $this->graphProvider->deltaItems = [
            $this->graphEvent('graph-ambiguous', 'Ambiguous Graph event'),
        ];

        $this->app->make(CalendarAccountGraphSyncExecutionService::class)
            ->executeIncremental($event['calendar_account_id'], $syncJob->id, 'calendar_global');

        $this->assertDatabaseCount('calendar_events', 1);
        $this->assertDatabaseCount('event_links', 0);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event['id'],
            'source_system' => 'calendar_global',
            'external_reference' => 'graph-ambiguous',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'graph_delta_ignored_ambiguous_external_reference',
            'entity_id' => $event['id'],
            'status' => 'ignored',
        ]);
    }

    public function test_reprocessing_calendar_global_create_job_does_not_duplicate_event_links(): void
    {
        Queue::fake();
        $this->graphProvider->createdProviderEventId = 'graph-reprocess-link';
        $event = $this->createCalendarGlobalEvent('agenda-global:reprocess');
        $firstSyncJob = $this->latestSyncJobForEvent($event, 'graph_event_create');

        $service = $this->app->make(GraphEventSyncOperationService::class);
        $service->executeCreate($event['id'], $firstSyncJob->id, 'calendar_global');

        $secondSyncJob = $this->createSyncJob('graph_event_create', $event);
        $service->executeCreate($event['id'], $secondSyncJob->id, 'calendar_global');

        $this->assertSame(1, $this->graphProvider->createCalls);
        $this->assertDatabaseCount('event_links', 1);
        $this->assertDatabaseHas('event_links', [
            'calendar_event_id' => $event['id'],
            'provider_event_id' => 'graph-reprocess-link',
        ]);
    }

    /**
     * @return array{id: string, calendar_account_id: string}
     */
    private function createCalendarGlobalEvent(string $externalReference, array $overrides = []): array
    {
        $payload = $this->calendarGlobalPayload(array_replace_recursive([
            'idempotency_key' => 'graph-link-safety-'.Str::uuid(),
            'external_reference' => $externalReference,
        ], $overrides));

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $payload);

        $response->assertCreated();

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    private function createCalendarAccount(string $ownerEmail = 'owner@example.test'): string
    {
        $ownerEmail = mb_strtolower($ownerEmail);
        $existing = DB::table('calendar_accounts')->where('owner_email', $ownerEmail)->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => 'team-a',
            'team_name' => 'Team A',
            'sector_code' => 'sector-a',
            'sector_name' => 'Sector A',
            'leader_email' => 'leader@example.test',
            'external_identifiers' => null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'entra_group',
            'organization_resolved_at' => now(),
            'sync_enabled' => true,
            'panel_access_enabled' => false,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'own_write_team_read')->value('id'),
            'last_synced_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);

        return $accountId;
    }

    private function createSyncJob(string $jobType, array $event): \App\Domain\Shared\Entities\SyncJob
    {
        return $this->createSyncJobForAccount($jobType, $event['calendar_account_id'], [
            'calendar_event_id' => $event['id'],
            'calendar_account_id' => $event['calendar_account_id'],
        ]);
    }

    private function createSyncJobForAccount(string $jobType, string $calendarAccountId, ?array $payload = null): \App\Domain\Shared\Entities\SyncJob
    {
        return $this->app->make(SyncJobWriteRepositoryInterface::class)->createPending(
            jobType: $jobType,
            sourceSystem: 'calendar_global',
            provider: 'microsoft_graph',
            payload: $payload ?? ['calendar_account_id' => $calendarAccountId],
            calendarAccountId: $calendarAccountId,
        );
    }

    private function latestSyncJobForEvent(array $event, string $jobType): \App\Domain\Shared\Entities\SyncJob
    {
        $syncJobId = DB::table('sync_jobs')
            ->where('job_type', $jobType)
            ->where('calendar_account_id', $event['calendar_account_id'])
            ->where(function ($query) use ($event): void {
                $query
                    ->where('payload->event_id', $event['id'])
                    ->orWhere('payload->calendar_event_id', $event['id']);
            })
            ->latest('created_at')
            ->value('id');

        $this->assertIsString($syncJobId);

        return $this->app->make(SyncJobWriteRepositoryInterface::class)->findById($syncJobId);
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

    /**
     * @return array<string, mixed>
     */
    private function graphPayloadForLastCreate(): array
    {
        $this->assertNotNull($this->graphProvider->lastCreateRequest);

        return $this->app->make(MicrosoftGraphEventMapper::class)
            ->toGraphPayload($this->graphProvider->lastCreateRequest);
    }

    /**
     * @return array<string, mixed>
     */
    private function graphPayloadForLastUpdate(): array
    {
        $this->assertNotNull($this->graphProvider->lastUpdateRequest);

        return $this->app->make(MicrosoftGraphEventMapper::class)
            ->toGraphPayload($this->graphProvider->lastUpdateRequest);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function graphEvent(string $providerEventId, string $subject, array $overrides = []): GraphEventResponse
    {
        $data = array_replace([
            'etag' => 'etag-'.$providerEventId,
            'webLink' => 'https://graph.example.test/events/'.$providerEventId,
            'body' => 'Graph body',
            'descriptionFormat' => 'text',
            'startsAt' => '2026-04-08T10:00:00-03:00',
            'endsAt' => '2026-04-08T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'isAllDay' => false,
            'isDeleted' => false,
            'categories' => ['Calendar Global'],
            'responseRequested' => true,
            'allowNewTimeProposals' => true,
            'hideAttendees' => false,
            'importance' => null,
            'sensitivity' => null,
            'showAs' => null,
            'location' => null,
            'locations' => null,
            'attendees' => null,
            'isOnlineMeeting' => false,
            'onlineMeetingProvider' => null,
            'onlineMeeting' => null,
            'recurrence' => null,
            'responseStatus' => null,
            'organizer' => ['email' => 'organizer@example.test', 'name' => 'Organizer'],
            'isOrganizer' => false,
        ], $overrides);

        return new GraphEventResponse(
            providerEventId: $providerEventId,
            etag: $data['etag'],
            webLink: $data['webLink'],
            subject: $subject,
            body: $data['body'],
            descriptionFormat: $data['descriptionFormat'],
            startsAt: $data['startsAt'],
            endsAt: $data['endsAt'],
            timezone: $data['timezone'],
            isAllDay: $data['isAllDay'],
            isDeleted: $data['isDeleted'],
            categories: $data['categories'],
            responseRequested: $data['responseRequested'],
            allowNewTimeProposals: $data['allowNewTimeProposals'],
            hideAttendees: $data['hideAttendees'],
            importance: $data['importance'],
            sensitivity: $data['sensitivity'],
            showAs: $data['showAs'],
            location: $data['location'],
            locations: $data['locations'],
            attendees: $data['attendees'],
            isOnlineMeeting: $data['isOnlineMeeting'],
            onlineMeetingProvider: $data['onlineMeetingProvider'],
            onlineMeeting: $data['onlineMeeting'],
            recurrence: $data['recurrence'],
            responseStatus: $data['responseStatus'],
            organizer: $data['organizer'],
            isOrganizer: $data['isOrganizer'],
        );
    }

    /**
     * @return array<mixed>
     */
    private function decodeJsonColumn(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        }

        return [];
    }

    private function storedRecurrence(string $table, string $keyColumn, string $keyValue): ?array
    {
        $value = DB::table($table)->where($keyColumn, $keyValue)->value('recurrence');

        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        return json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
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
            'external_reference' => 'agenda-global:link-safety',
            'organization' => [
                'team_code' => 'TEAM-A',
                'team_name' => 'Team A',
                'sector_code' => 'SECTOR-1',
                'sector_name' => 'Operations',
                'leader_email' => 'leader@example.test',
            ],
        ], $overrides);

        $this->createCalendarAccount((string) ($payload['owner_email'] ?? 'owner@example.test'));

        return $payload;
    }
}

final class RecordingGraphEventProvider implements GraphEventProviderInterface
{
    public int $createCalls = 0;

    public int $updateCalls = 0;

    public int $getEventCalls = 0;

    public ?GraphCreateEventRequest $lastCreateRequest = null;

    public ?GraphUpdateEventRequest $lastUpdateRequest = null;

    /** @var array<int, GraphEventResponse> */
    public array $deltaItems = [];

    /** @var array<int, GraphEventResponse> */
    public array $rangeItems = [];

    /** @var array<string, GraphEventResponse> */
    public array $getEventResponses = [];

    /** @var array<int, GraphDeltaEventsResponse> */
    public array $deltaPages = [];

    /** @var array<int, GraphDeltaEventsRequest> */
    public array $deltaRequests = [];

    /** @var array<int, GraphListEventsRequest> */
    public array $rangeRequests = [];

    public int $deltaHydrationGetCount = 0;

    public bool $throwRateLimit = false;

    public string $createdProviderEventId = 'graph-created-safe';

    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse
    {
        $this->createCalls++;
        $this->lastCreateRequest = $request;

        return new GraphEventResponse(
            providerEventId: $this->createdProviderEventId,
            subject: $request->subject,
            startsAt: $request->startDate,
            endsAt: $request->endDate,
            timezone: $request->timeZone,
            isAllDay: $request->isAllDay,
        );
    }

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse
    {
        $this->updateCalls++;
        $this->lastUpdateRequest = $request;

        return new GraphEventResponse(
            providerEventId: $request->providerEventId,
            subject: $request->subject,
            startsAt: $request->startDate,
            endsAt: $request->endDate,
            timezone: $request->timeZone,
            isAllDay: $request->isAllDay,
        );
    }

    public function deleteEvent(GraphDeleteEventRequest $request): void
    {
    }

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse
    {
        $this->getEventCalls++;

        return $this->getEventResponses[$request->providerEventId]
            ?? new GraphEventResponse(
                providerEventId: $request->providerEventId,
                subject: null,
                startsAt: '2026-04-08T10:00:00-03:00',
                endsAt: '2026-04-08T11:00:00-03:00',
            );
    }

    public function listEventsByRange(GraphListEventsRequest $request): array
    {
        $this->rangeRequests[] = $request;

        if ($this->throwRateLimit) {
            throw new GraphRateLimitException(
                message: 'Internal Graph rate limit reached for the current minute window.',
                retryAfterSeconds: 60,
            );
        }

        return $this->rangeItems;
    }

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse
    {
        $this->deltaRequests[] = $request;

        if ($this->throwRateLimit) {
            throw new GraphRateLimitException(
                message: 'Internal Graph rate limit reached for the current minute window.',
                retryAfterSeconds: 60,
            );
        }

        if ($this->deltaPages !== []) {
            return array_shift($this->deltaPages);
        }

        $items = $this->deltaItems;
        $hydrationGetCount = $this->deltaHydrationGetCount;

        foreach ($items as $index => $item) {
            if (! MicrosoftGraphCalendarClient::requiresDeltaHydration($item)) {
                continue;
            }

            if (! array_key_exists($item->providerEventId, $this->getEventResponses)) {
                continue;
            }

            $items[$index] = $this->getEvent(new GraphGetEventRequest(
                userId: $request->userId,
                calendarId: $request->calendarId,
                providerEventId: $item->providerEventId,
                sourceSystem: $request->sourceSystem,
            ));
            $hydrationGetCount++;
        }

        return new GraphDeltaEventsResponse(
            items: $items,
            nextToken: null,
            deltaToken: 'delta-token',
            rawItemCount: count($items),
            hydrationGetCount: $hydrationGetCount,
        );
    }
}

final class RecordingGraphCategoryProvisioner implements GraphCategoryProvisionerInterface
{
    /** @var array<int, array{userId:string,displayName:string}> */
    public array $requests = [];

    public function ensureCategoryExists(GraphEnsureCategoryRequest $request): void
    {
        $this->requests[] = [
            'userId' => $request->userId,
            'displayName' => $request->displayName,
        ];
    }
}
