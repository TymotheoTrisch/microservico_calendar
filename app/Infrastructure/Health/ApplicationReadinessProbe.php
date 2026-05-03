<?php

namespace App\Infrastructure\Health;

use App\Application\Contracts\ReadinessProbeInterface;
use App\Application\DTOs\DependencyCheckResult;
use App\Application\DTOs\ReadinessCheckResult;
use App\Domain\CalendarEvent\Enums\EventType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class ApplicationReadinessProbe implements ReadinessProbeInterface
{
    public function check(): ReadinessCheckResult
    {
        return new ReadinessCheckResult([
            $this->databaseCheck(),
            $this->calendarEventDataIntegrityCheck(),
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

    private function calendarEventDataIntegrityCheck(): DependencyCheckResult
    {
        try {
            $validEventTypes = array_map(
                static fn (EventType $eventType): string => $eventType->value,
                EventType::cases(),
            );

            $invalidEventTypes = [
                'calendar_events' => $this->invalidEventTypesForTable('calendar_events', $validEventTypes),
                'calendar_event_read_models' => $this->invalidEventTypesForTable('calendar_event_read_models', $validEventTypes),
            ];

            $details = [];

            foreach ($invalidEventTypes as $table => $counts) {
                if ($counts === []) {
                    continue;
                }

                $formattedCounts = [];

                foreach ($counts as $eventType => $count) {
                    $formattedCounts[] = sprintf('%s=%d', $eventType, $count);
                }

                $details[] = sprintf('%s: %s', $table, implode(', ', $formattedCounts));
            }

            if ($details !== []) {
                return new DependencyCheckResult(
                    'calendar_event_data_integrity',
                    'down',
                    'Invalid calendar event_type values found. '.implode('; ', $details).'. Run data reconciliation before serving API traffic.',
                );
            }

            return new DependencyCheckResult('calendar_event_data_integrity', 'up');
        } catch (Throwable) {
            return new DependencyCheckResult(
                'calendar_event_data_integrity',
                'down',
                'Calendar event data integrity check failed.',
            );
        }
    }

    /**
     * @param  array<int, string>  $validEventTypes
     * @return array<string, int>
     */
    private function invalidEventTypesForTable(string $table, array $validEventTypes): array
    {
        return DB::table($table)
            ->select('event_type', DB::raw('count(*) as total'))
            ->whereNotIn('event_type', $validEventTypes)
            ->groupBy('event_type')
            ->pluck('total', 'event_type')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();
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
