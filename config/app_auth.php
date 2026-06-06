<?php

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
    'enabled' => $parseBoolean(env('APP_AUTH_ENABLED', 'true'), true),
    'driver' => env('APP_AUTH_DRIVER', 'local_session'),
    'session_ttl_minutes' => (int) env('APP_AUTH_SESSION_TTL_MINUTES', 480),
    'refresh_grace_minutes' => (int) env('APP_AUTH_REFRESH_GRACE_MINUTES', 15),
    'user_session_absolute_ttl_minutes' => (int) env('APP_AUTH_USER_SESSION_ABSOLUTE_TTL_MINUTES', 480),
    'service_session_absolute_ttl_minutes' => (int) env('APP_AUTH_SERVICE_SESSION_ABSOLUTE_TTL_MINUTES', 1440),
    'last_seen_update_interval_seconds' => (int) env('APP_AUTH_LAST_SEEN_UPDATE_INTERVAL_SECONDS', 300),
    'login_rate_limit_per_minute' => (int) env('APP_AUTH_LOGIN_RATE_LIMIT_PER_MINUTE', 20),
    'login_rate_limit_decay_seconds' => (int) env('APP_AUTH_LOGIN_RATE_LIMIT_DECAY_SECONDS', 60),
    'refresh_rate_limit_per_minute' => (int) env('APP_AUTH_REFRESH_RATE_LIMIT_PER_MINUTE', 60),
    'refresh_rate_limit_decay_seconds' => (int) env('APP_AUTH_REFRESH_RATE_LIMIT_DECAY_SECONDS', 60),
    'service_secret_pepper' => env('APP_AUTH_SERVICE_SECRET_PEPPER', ''),
    'token_bytes' => (int) env('APP_AUTH_TOKEN_BYTES', 48),
    'entra_user_login' => [
        'enabled' => $parseBoolean(env('APP_AUTH_ENTRA_USER_LOGIN_ENABLED', 'false'), false),
        'tenant_id' => env('APP_AUTH_ENTRA_TENANT_ID', ''),
        'allowed_audiences' => array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            explode(',', (string) env('APP_AUTH_ENTRA_ALLOWED_AUDIENCES', '')),
        ))),
        'jwks_cache_seconds' => (int) env('APP_AUTH_ENTRA_JWKS_CACHE_SECONDS', 3600),
    ],
];
