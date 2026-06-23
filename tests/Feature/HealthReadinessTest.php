<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class HealthReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_reports_ready_without_legacy_type_integrity_check(): void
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

        $response = $this->getJson('/api/health/ready');

        $response
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
