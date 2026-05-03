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
    'auth' => [
        'enabled' => $parseBoolean(env('ADMIN_AUTH_ENABLED', true), true),
        'bootstrap_email' => env('ADMIN_BOOTSTRAP_EMAIL'),
        'bootstrap_name' => env('ADMIN_BOOTSTRAP_NAME', 'Calendar Admin'),
        'bootstrap_password_hash' => env('ADMIN_BOOTSTRAP_PASSWORD_HASH'),
        'token_secret' => env('ADMIN_TOKEN_SECRET'),
        'token_ttl_minutes' => (int) env('ADMIN_TOKEN_TTL_MINUTES', 480),
        'bootstrap_roles' => $parseList(env('ADMIN_BOOTSTRAP_ROLES', 'platform_admin'), ['platform_admin']),
    ],
];
