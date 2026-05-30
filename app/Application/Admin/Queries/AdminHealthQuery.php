<?php

namespace App\Application\Admin\Queries;

use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class AdminHealthQuery
{
    public function __construct(private readonly OperationalDateTimeFormatter $dateTimeFormatter)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        $checks = [
            $this->apiCheck(),
            $this->databaseCheck(),
            $this->queueCheck(),
            $this->cacheCheck(),
            $this->graphConfigurationCheck(),
        ];

        $overall = collect($checks)->contains(fn (array $check): bool => $check['status'] === 'down')
            ? 'degraded'
            : 'ok';

        return [
            'status' => $overall,
            'environment' => app()->environment(),
            'version' => config('app.service_slug', config('app.name')),
            'server_time' => $this->dateTimeFormatter->format(now()),
            'server_time_utc' => $this->dateTimeFormatter->format(now()),
            'application_timezone' => (string) config('app.timezone', 'UTC'),
            'display_timezone' => (string) config('admin.display_timezone', 'America/Sao_Paulo'),
            'checks' => $checks,
        ];
    }

    /**
     * @return array{name: string, status: string, details: array<string, mixed>}
     */
    private function apiCheck(): array
    {
        return ['name' => 'api', 'status' => 'ok', 'details' => ['message' => 'Admin API responding']];
    }

    /**
     * @return array{name: string, status: string, details: array<string, mixed>}
     */
    private function databaseCheck(): array
    {
        try {
            DB::select('select 1');

            return ['name' => 'database', 'status' => 'ok', 'details' => (object) []];
        } catch (\Throwable $throwable) {
            return ['name' => 'database', 'status' => 'down', 'details' => ['error' => $throwable::class]];
        }
    }

    /**
     * @return array{name: string, status: string, details: array<string, mixed>}
     */
    private function queueCheck(): array
    {
        return [
            'name' => 'queue',
            'status' => 'ok',
            'details' => ['connection' => Queue::getDefaultDriver()],
        ];
    }

    /**
     * @return array{name: string, status: string, details: array<string, mixed>}
     */
    private function cacheCheck(): array
    {
        try {
            Cache::put('admin-health-check', 'ok', 5);

            return ['name' => 'cache', 'status' => 'ok', 'details' => ['store' => config('cache.default')]];
        } catch (\Throwable $throwable) {
            return ['name' => 'cache', 'status' => 'down', 'details' => ['error' => $throwable::class]];
        }
    }

    /**
     * @return array{name: string, status: string, details: array<string, mixed>}
     */
    private function graphConfigurationCheck(): array
    {
        $configured = trim((string) config('services.microsoft_graph.tenant_id')) !== ''
            && trim((string) config('services.microsoft_graph.client_id')) !== ''
            && trim((string) config('services.microsoft_graph.client_secret')) !== '';

        return [
            'name' => 'graph_connectivity',
            'status' => $configured ? 'configured' : 'not_configured',
            'details' => ['message' => 'No live Graph call is executed in phase 1 health.'],
        ];
    }
}
