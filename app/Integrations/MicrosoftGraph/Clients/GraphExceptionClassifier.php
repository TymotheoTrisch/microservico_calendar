<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use App\Integrations\MicrosoftGraph\Exceptions\GraphAuthenticationException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphDeltaTokenExpiredException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphIntegrationException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphRateLimitException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphTimeoutException;
use App\Integrations\MicrosoftGraph\Exceptions\GraphTransientException;
use GuzzleHttp\Exception\ConnectException;
use Throwable;

class GraphExceptionClassifier
{
    public function classify(Throwable $throwable): GraphIntegrationException
    {
        if ($throwable instanceof GraphIntegrationException) {
            return $throwable;
        }

        if ($throwable instanceof ConnectException || $this->looksLikeTimeout($throwable)) {
            return new GraphTimeoutException(previous: $throwable);
        }

        $statusCode = $this->resolveStatusCode($throwable);

        if ($statusCode === 429) {
            return new GraphRateLimitException(
                retryAfterSeconds: $this->resolveRetryAfterSeconds($throwable),
                previous: $throwable,
            );
        }

        if ($statusCode === 401 || $statusCode === 403) {
            return new GraphAuthenticationException(
                message: 'Microsoft Graph authentication/authorization failed.',
                statusCode: $statusCode,
                previous: $throwable,
            );
        }

        if ($statusCode === 408) {
            return new GraphTimeoutException(previous: $throwable);
        }

        if ($statusCode === 410 && $this->looksLikeExpiredDeltaToken($throwable)) {
            return new GraphDeltaTokenExpiredException(
                message: $throwable->getMessage() !== '' ? $throwable->getMessage() : 'Microsoft Graph delta token expired.',
                previous: $throwable,
            );
        }

        if ($statusCode >= 500) {
            return new GraphTransientException(
                message: 'Microsoft Graph transient server error.',
                statusCode: $statusCode,
                previous: $throwable,
            );
        }

        return new GraphPermanentException(
            message: $throwable->getMessage() !== '' ? $throwable->getMessage() : 'Microsoft Graph request failed.',
            statusCode: $statusCode > 0 ? $statusCode : 400,
            previous: $throwable,
        );
    }

    private function resolveStatusCode(Throwable $throwable): int
    {
        if (method_exists($throwable, 'getResponseStatusCode')) {
            $statusCode = (int) $throwable->getResponseStatusCode();

            return $statusCode > 0 ? $statusCode : (int) $throwable->getCode();
        }

        return (int) $throwable->getCode();
    }

    private function looksLikeTimeout(Throwable $throwable): bool
    {
        $message = strtolower($throwable->getMessage());

        return str_contains($message, 'timeout') || str_contains($message, 'timed out');
    }

    private function looksLikeExpiredDeltaToken(Throwable $throwable): bool
    {
        $message = strtolower($throwable->getMessage());

        return str_contains($message, 'syncstatenotfound')
            || str_contains($message, 'sync state generation')
            || str_contains($message, 'deltatoken')
            || str_contains($message, 'delta token');
    }

    private function resolveRetryAfterSeconds(Throwable $throwable): ?int
    {
        if (! method_exists($throwable, 'getResponseHeaders')) {
            return null;
        }

        /** @var array<string, array<string>> $headers */
        $headers = (array) $throwable->getResponseHeaders();
        $retryAfterHeader = $headers['Retry-After'][0] ?? $headers['retry-after'][0] ?? null;

        if ($retryAfterHeader === null) {
            return null;
        }

        $retryAfterSeconds = (int) $retryAfterHeader;

        return $retryAfterSeconds > 0 ? $retryAfterSeconds : null;
    }
}
