<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use App\Integrations\MicrosoftGraph\Exceptions\GraphRateLimitException;
use Illuminate\Support\Facades\Cache;

class GraphRateLimitGuard
{
    public function __construct(
        private readonly int $rateLimitPerMinute,
    ) {
    }

    public function enforce(string $sourceSystem, string $accountIdentifier): void
    {
        if ($this->rateLimitPerMinute <= 0) {
            return;
        }

        $cache = Cache::store($this->cacheStore());
        $bucketKey = $this->bucketKey($sourceSystem, $accountIdentifier, now()->format('YmdHi'));

        $hits = $cache->increment($bucketKey);

        if ($hits === 1) {
            $cache->put($bucketKey, 1, now()->addMinute());
        }

        if ($hits > $this->rateLimitPerMinute) {
            throw new GraphRateLimitException(
                message: 'Internal Graph rate limit reached for the current minute window.',
                retryAfterSeconds: 60,
            );
        }
    }

    /**
     * Clears recent rate-limit buckets for operational recovery.
     */
    public function clear(string $sourceSystem, string $accountIdentifier, int $lookbackMinutes = 5, int $lookaheadMinutes = 1): int
    {
        if ($this->rateLimitPerMinute <= 0) {
            return 0;
        }

        $cache = Cache::store($this->cacheStore());
        $cleared = 0;
        $now = now();

        for ($offset = -max(0, $lookbackMinutes); $offset <= max(0, $lookaheadMinutes); $offset++) {
            $bucketKey = $this->bucketKey(
                $sourceSystem,
                $accountIdentifier,
                $now->copy()->addMinutes($offset)->format('YmdHi'),
            );

            if ($cache->pull($bucketKey) !== null) {
                $cleared++;
            }
        }

        return $cleared;
    }

    private function cacheStore(): string
    {
        return config('cache.default') === 'redis' ? 'redis' : (string) config('cache.default');
    }

    private function bucketKey(string $sourceSystem, string $accountIdentifier, string $window): string
    {
        return sprintf('graph:rate:%s:%s:%s', $sourceSystem, $accountIdentifier, $window);
    }
}
