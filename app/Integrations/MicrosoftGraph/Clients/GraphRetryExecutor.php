<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use App\Integrations\MicrosoftGraph\Exceptions\GraphIntegrationException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphRateLimitException;
use Throwable;

class GraphRetryExecutor
{
    public function __construct(
        private readonly GraphExceptionClassifier $exceptionClassifier,
        private readonly int $maxAttempts,
        private readonly int $retryBaseMs,
    ) {
    }

    /**
     * @template TResult
     * @param  callable(): TResult  $operation
     * @return TResult
     */
    public function run(callable $operation): mixed
    {
        $attempt = 0;

        do {
            $attempt++;

            try {
                return $operation();
            } catch (Throwable $throwable) {
                $classified = $this->exceptionClassifier->classify($throwable);

                if (! $classified->isRetryable() || $attempt >= $this->maxAttempts) {
                    throw $classified;
                }

                $this->sleepForRetry($attempt, $classified);
            }
        } while (true);
    }

    private function sleepForRetry(int $attempt, GraphIntegrationException $exception): void
    {
        if ($exception instanceof GraphRateLimitException && $exception->retryAfterSeconds !== null) {
            usleep($exception->retryAfterSeconds * 1_000_000);

            return;
        }

        $baseMs = max(1, $this->retryBaseMs);
        $sleepMs = $baseMs * (2 ** ($attempt - 1));
        usleep($sleepMs * 1000);
    }
}
