<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ProfileApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('performance.profiling.enabled', false)) {
            return $next($request);
        }

        $startedAt = hrtime(true);
        $queryCount = 0;
        $sqlTimeMs = 0.0;
        $slowCounts = [
            '100' => 0,
            '250' => 0,
            '500' => 0,
        ];
        $slowestQuery = [
            'time_ms' => 0.0,
            'sql' => null,
        ];

        DB::listen(function (QueryExecuted $query) use (&$queryCount, &$sqlTimeMs, &$slowCounts, &$slowestQuery): void {
            $queryCount++;
            $timeMs = (float) $query->time;
            $sqlTimeMs += $timeMs;

            foreach ([100, 250, 500] as $threshold) {
                if ($timeMs >= $threshold) {
                    $slowCounts[(string) $threshold]++;
                }
            }

            if ($timeMs > $slowestQuery['time_ms']) {
                $slowestQuery = [
                    'time_ms' => $timeMs,
                    'sql' => $this->sanitizeSql($query->sql),
                ];
            }
        });

        $response = null;
        $throwable = null;

        try {
            $response = $next($request);

            return $response;
        } catch (Throwable $exception) {
            $throwable = $exception;

            throw $exception;
        } finally {
            $durationMs = (hrtime(true) - $startedAt) / 1_000_000;
            $adminActor = $request->attributes->get('admin_actor');
            $operationalActor = $request->attributes->get('operational_actor');

            Log::info('api_performance_profile', [
                'method' => $request->method(),
                'path' => $request->path(),
                'route_name' => $request->route()?->getName(),
                'route_action' => $request->route()?->getActionName(),
                'status' => $response?->getStatusCode(),
                'duration_ms' => round($durationMs, 2),
                'query_count' => $queryCount,
                'sql_time_ms' => round($sqlTimeMs, 2),
                'slow_queries_100_ms' => $slowCounts['100'],
                'slow_queries_250_ms' => $slowCounts['250'],
                'slow_queries_500_ms' => $slowCounts['500'],
                'slowest_query_ms' => round($slowestQuery['time_ms'], 2),
                'slowest_query_sql' => $slowestQuery['sql'],
                'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                'request_id' => $request->attributes->get('request_id'),
                'correlation_id' => $request->attributes->get('correlation_id'),
                'source_system' => $request->attributes->get('source_system'),
                'admin_actor_id' => is_object($adminActor) && property_exists($adminActor, 'id') ? $adminActor->id : null,
                'app_session_id' => $request->attributes->get('app_session')?->getAttribute('id'),
                'api_consumer_id' => $request->attributes->get('authenticated_consumer_model')?->getAttribute('id'),
                'exception' => $throwable !== null ? $throwable::class : null,
            ]);
        }
    }

    private function sanitizeSql(string $sql): string
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql)) ?? trim($sql);
        $sql = preg_replace(
            "/'(?:[^'\\\\]|\\\\.)*'/",
            "'?'",
            $sql,
        ) ?? $sql;

        $maxLength = max(120, (int) config('performance.profiling.max_logged_sql_length', 1200));

        if (strlen($sql) > $maxLength) {
            return substr($sql, 0, $maxLength - 3).'...';
        }

        return $sql;
    }
}
