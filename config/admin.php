<?php

$parseBoolean = static function (mixed $value, bool $default = true): bool {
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

$parseList = static function (?string $value, array $default = []): array {
    if ($value === null || trim($value) === '') {
        return $default;
    }

    return array_values(array_filter(array_map(
        static fn (string $item): string => trim($item),
        explode(',', $value),
    )));
};

return [
    'display_timezone' => env('ADMIN_DISPLAY_TIMEZONE', 'America/Sao_Paulo'),

    'dashboard' => [
        'cache_seconds' => (int) env('ADMIN_DASHBOARD_CACHE_SECONDS', 10),
    ],

    'auth' => [
        'enabled' => $parseBoolean(env('ADMIN_AUTH_ENABLED', true), true),
        'driver' => env('ADMIN_AUTH_DRIVER', 'entra'),
        'bootstrap_enabled' => $parseBoolean(env('ADMIN_BOOTSTRAP_ENABLED', true), true),
        'bootstrap_email' => env('ADMIN_BOOTSTRAP_EMAIL'),
        'bootstrap_name' => env('ADMIN_BOOTSTRAP_NAME', 'Calendar Admin'),
        'bootstrap_password_hash' => env('ADMIN_BOOTSTRAP_PASSWORD_HASH'),
        'token_secret' => env('ADMIN_TOKEN_SECRET'),
        'token_ttl_minutes' => (int) env('ADMIN_TOKEN_TTL_MINUTES', env('ADMIN_SESSION_TTL_MINUTES', 480)),
        'session_ttl_minutes' => (int) env('ADMIN_SESSION_TTL_MINUTES', env('ADMIN_TOKEN_TTL_MINUTES', 480)),
        'session_refresh_grace_minutes' => (int) env('ADMIN_SESSION_REFRESH_GRACE_MINUTES', 15),
        'session_refresh_rotation_window_minutes' => (int) env('ADMIN_SESSION_REFRESH_ROTATION_WINDOW_MINUTES', 15),
        'last_seen_write_interval_seconds' => (int) env('ADMIN_SESSION_LAST_SEEN_WRITE_INTERVAL_SECONDS', 60),
        'expose_token_in_response' => $parseBoolean(env('ADMIN_EXPOSE_TOKEN_IN_RESPONSE', false), false),
        'allow_authorization_header' => $parseBoolean(env('ADMIN_ALLOW_AUTHORIZATION_HEADER', false), false),
        'cookie' => [
            'name' => env('ADMIN_SESSION_COOKIE_NAME', 'calendar_admin_session'),
            'path' => env('ADMIN_SESSION_COOKIE_PATH', '/api/admin'),
            'domain' => env('ADMIN_SESSION_COOKIE_DOMAIN'),
            'secure' => $parseBoolean(env('ADMIN_SESSION_COOKIE_SECURE', env('APP_ENV') === 'production' ? 'true' : 'false'), env('APP_ENV') === 'production'),
            'same_site' => env('ADMIN_SESSION_COOKIE_SAME_SITE', 'Lax'),
        ],
        'bootstrap_roles' => $parseList(env('ADMIN_BOOTSTRAP_ROLES', 'platform_admin'), ['platform_admin']),
        'rate_limits' => [
            'login' => [
                'max_attempts' => (int) env('ADMIN_AUTH_LOGIN_RATE_LIMIT_PER_MINUTE', 20),
                'decay_seconds' => (int) env('ADMIN_AUTH_LOGIN_RATE_LIMIT_DECAY_SECONDS', 60),
            ],
            'entra' => [
                'max_attempts' => (int) env('ADMIN_AUTH_ENTRA_RATE_LIMIT_PER_MINUTE', 20),
                'decay_seconds' => (int) env('ADMIN_AUTH_ENTRA_RATE_LIMIT_DECAY_SECONDS', 60),
            ],
            'refresh' => [
                'max_attempts' => (int) env('ADMIN_AUTH_REFRESH_RATE_LIMIT_PER_MINUTE', 60),
                'decay_seconds' => (int) env('ADMIN_AUTH_REFRESH_RATE_LIMIT_DECAY_SECONDS', 60),
            ],
            'operational_token_test' => [
                'max_attempts' => (int) env('ADMIN_OPERATIONAL_TOKEN_TEST_RATE_LIMIT_PER_MINUTE', 6),
                'decay_seconds' => (int) env('ADMIN_OPERATIONAL_TOKEN_TEST_RATE_LIMIT_DECAY_SECONDS', 60),
            ],
        ],
        'operational_token_test' => [
            'enabled' => $parseBoolean(
                env('ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED', env('APP_ENV') === 'production' ? 'false' : 'true'),
                env('APP_ENV') !== 'production',
            ),
            'blocked_environments' => $parseList(env('ADMIN_OPERATIONAL_TOKEN_TEST_BLOCKED_ENVIRONMENTS', 'production'), ['production']),
        ],
        'auto_provision_enabled' => $parseBoolean(env('ADMIN_ENTRA_AUTO_PROVISION_ENABLED', false), false),
        'auto_provision_require_calendar_account' => $parseBoolean(env('ADMIN_ENTRA_AUTO_PROVISION_REQUIRE_CALENDAR_ACCOUNT', true), true),
        'auto_provision_default_role' => env('ADMIN_ENTRA_AUTO_PROVISION_DEFAULT_ROLE', 'operations_viewer'),
        'auto_provision_default_calendar_profile' => env('ADMIN_ENTRA_AUTO_PROVISION_DEFAULT_CALENDAR_PROFILE', 'own_read_only'),
        'auto_provision_allowed_domains' => $parseList(env('ADMIN_ENTRA_AUTO_PROVISION_ALLOWED_DOMAINS', ''), []),
        'auto_provision_allowed_group_ids' => $parseList(env('ADMIN_ENTRA_AUTO_PROVISION_ALLOWED_GROUP_IDS', ''), []),
    ],
    'entra' => [
        'tenant_id' => env('ADMIN_ENTRA_TENANT_ID'),
        'client_id' => env('ADMIN_ENTRA_CLIENT_ID'),
        'expected_audience' => env('ADMIN_ENTRA_EXPECTED_AUDIENCE', env('ADMIN_ENTRA_CLIENT_ID')),
        'jwks_cache_seconds' => (int) env('ADMIN_ENTRA_JWKS_CACHE_SECONDS', 3600),
    ],
];
