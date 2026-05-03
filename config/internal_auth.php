<?php

$parseStructuredConsumers = static function (?string $value): array {
    if ($value === null || trim($value) === '') {
        return [];
    }

    $decoded = json_decode($value, true);

    return is_array($decoded) ? $decoded : [];
};

$parseBoolean = static function (mixed $value, bool $default = false): bool {
    if (is_bool($value)) {
        return $value;
    }

    if ($value === null) {
        return $default;
    }

    return match (strtolower(trim((string) $value))) {
        '1', 'true', 'yes', 'on' => true,
        '0', 'false', 'no', 'off', '' => false,
        default => $default,
    };
};

return [
    'consumers' => $parseStructuredConsumers(env('INTERNAL_AUTH_CONSUMERS_JSON', '')),
    'entra' => [
        'tenant_id' => env('ENTRA_TENANT_ID', ''),
        'expected_audience' => env('ENTRA_EXPECTED_AUDIENCE', 'api://calendar-global-api'),
        'jwks_cache_seconds' => (int) env('ENTRA_JWKS_CACHE_SECONDS', 3600),
    ],
    'deprecated' => [
        'fixed_bearer_tokens' => 'INTERNAL_AUTH_CONSUMERS and access_tokens are deprecated and ignored by the authentication pipeline.',
        'static_signatures' => 'X-Request-Signature and signing_secrets are deprecated and ignored by the authentication pipeline.',
    ],
    'reject_placeholder_credentials' => $parseBoolean(
        env('INTERNAL_AUTH_REJECT_PLACEHOLDER_CREDENTIALS', env('APP_ENV') === 'production' ? 'true' : 'false'),
        env('APP_ENV') === 'production',
    ),
    'rate_limit_per_minute' => (int) env('INTERNAL_RATE_LIMIT_PER_MINUTE', 120),
    'rate_limit_decay_seconds' => (int) env('INTERNAL_RATE_LIMIT_DECAY_SECONDS', 60),
    'invalid_rate_limit_per_minute' => (int) env('INTERNAL_INVALID_RATE_LIMIT_PER_MINUTE', 30),
    'invalid_rate_limit_decay_seconds' => (int) env('INTERNAL_INVALID_RATE_LIMIT_DECAY_SECONDS', 60),
];
