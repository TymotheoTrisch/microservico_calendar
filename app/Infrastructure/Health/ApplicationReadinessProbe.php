<?php

namespace App\Infrastructure\Health;

use App\Application\Contracts\ReadinessProbeInterface;
use App\Application\DTOs\DependencyCheckResult;
use App\Application\DTOs\ReadinessCheckResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class ApplicationReadinessProbe implements ReadinessProbeInterface
{
    public function check(): ReadinessCheckResult
    {
        return new ReadinessCheckResult([
            $this->databaseCheck(),
            $this->redisCheck(),
        ]);
    }

    private function databaseCheck(): DependencyCheckResult
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');

            return new DependencyCheckResult('database', 'up');
        } catch (Throwable) {
            return new DependencyCheckResult('database', 'down', 'Database connection check failed.');
        }
    }

    private function redisCheck(): DependencyCheckResult
    {
        try {
            $response = Redis::connection()->ping();
            $normalized = is_bool($response) ? $response : strtoupper((string) $response);

            if ($normalized === true || $normalized === 'PONG' || $normalized === '+PONG') {
                return new DependencyCheckResult('redis', 'up');
            }

            return new DependencyCheckResult('redis', 'down', 'Redis ping failed.');
        } catch (Throwable) {
            return new DependencyCheckResult('redis', 'down', 'Redis ping failed.');
        }
    }
}
