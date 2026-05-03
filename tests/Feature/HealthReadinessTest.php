<?php

namespace Tests\Feature;

use App\Support\Http\ApiErrorResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;
use ValueError;

class HealthReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_reports_calendar_event_data_integrity_failures(): void
    {
        Redis::shouldReceive('connection')
            ->once()
            ->andReturn(new class
            {
                public function ping(): string
                {
                    return 'PONG';
                }
            });

        $eventId = (string) Str::uuid();
        $now = now();

        DB::table('calendar_events')->insert([
            'id' => $eventId,
            'event_type' => 'calendar_global_event',
            'authority' => 'microsoft_graph_precedence',
            'source_system' => 'calendar_global',
            'title' => 'Stale event type',
            'starts_at' => $now,
            'ends_at' => $now->copy()->addHour(),
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('calendar_event_read_models')->insert([
            'id' => (string) Str::uuid(),
            'calendar_event_id' => $eventId,
            'event_type' => 'calendar_global_event',
            'authority' => 'microsoft_graph_precedence',
            'source_system' => 'calendar_global',
            'title' => 'Stale event type',
            'starts_at' => $now,
            'ends_at' => $now->copy()->addHour(),
            'timezone' => 'UTC',
            'is_all_day' => false,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $response = $this->getJson('/api/health/ready');

        $response
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'SERVICE_NOT_READY')
            ->assertJsonPath('details.0.dependency', 'calendar_event_data_integrity')
            ->assertJsonPath('details.0.status', 'down');

        $this->assertStringContainsString(
            'calendar_global_event=1',
            $response->json('details.0.message'),
        );
    }

    public function test_calendar_event_type_value_error_returns_data_integrity_error(): void
    {
        $request = Request::create('/api/events', 'GET');
        $request->attributes->set('request_id', 'test-request-id');

        $response = ApiErrorResponse::fromThrowable(
            $request,
            new ValueError('"calendar_global_event" is not a valid backing value for enum App\Domain\CalendarEvent\Enums\EventType'),
        );

        $payload = $response->getData(true);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(false, $payload['success']);
        $this->assertSame('DATA_INTEGRITY_ERROR', $payload['error_code']);
        $this->assertSame('test-request-id', $payload['request_id']);
        $this->assertSame('invalid_calendar_event_type', $payload['details']['reason']);
    }
}
