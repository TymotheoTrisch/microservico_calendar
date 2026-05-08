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

$parseCsv = static function (?string $value, array $default): array {
    if ($value === null || trim($value) === '') {
        return $default;
    }

    return array_values(array_filter(array_map(
        static fn (string $item): string => trim($item),
        explode(',', $value),
    ), static fn (string $item): bool => $item !== ''));
};

$parseGroupClassificationRules = static function () use ($parseCsv): array {
    $jsonRules = env('ENTRA_ORG_GROUP_CLASSIFICATION_RULES');

    if (is_string($jsonRules) && trim($jsonRules) !== '') {
        $decoded = json_decode($jsonRules, true);

        if (is_array($decoded)) {
            return array_values(array_filter($decoded, static fn (mixed $rule): bool => is_array($rule)));
        }
    }

    $rules = [];

    foreach ($parseCsv(env('ENTRA_ORG_TEAM_GROUP_PREFIXES'), ['Equipe ']) as $prefix) {
        $rules[] = ['type' => 'team', 'name_prefix' => $prefix];
    }

    foreach ($parseCsv(env('ENTRA_ORG_SECTOR_GROUP_PREFIXES'), ['Setor ']) as $prefix) {
        $rules[] = ['type' => 'sector', 'name_prefix' => $prefix];
    }

    return $rules;
};

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'microsoft_graph' => [
        'tenant_id' => env('MICROSOFT_GRAPH_TENANT_ID', ''),
        'client_id' => env('MICROSOFT_GRAPH_CLIENT_ID', ''),
        'client_secret' => env('MICROSOFT_GRAPH_CLIENT_SECRET', ''),
        'scope' => env('MICROSOFT_GRAPH_SCOPE', 'https://graph.microsoft.com/.default'),
        'base_url' => env('MICROSOFT_GRAPH_BASE_URL', 'https://graph.microsoft.com'),
        'timeout_seconds' => (int) env('MICROSOFT_GRAPH_TIMEOUT_SECONDS', 10),
        'retry_attempts' => (int) env('MICROSOFT_GRAPH_RETRY_ATTEMPTS', 3),
        'retry_base_ms' => (int) env('MICROSOFT_GRAPH_RETRY_BASE_MS', 250),
        'rate_limit_per_minute' => (int) env('MICROSOFT_GRAPH_RATE_LIMIT_PER_MINUTE', 60),
        'windows_timezone_map' => json_decode((string) env('MICROSOFT_GRAPH_WINDOWS_TIMEZONE_MAP', '[]'), true) ?: [],
        'categories' => [
            'home_office' => [
                'display_name' => 'Home Office',
                'color' => 'preset9',
            ],
            'holiday' => [
                'display_name' => 'Holiday',
                'color' => 'preset1',
            ],
            'blackout_period' => [
                'display_name' => 'No Home Office / Leave',
                'color' => 'preset4',
            ],
            'calendar_global' => [
                'display_name' => 'Calendar Global',
                'color' => 'preset7',
            ],
        ],
    ],

    'sync' => [
        'full_lookback_days' => (int) env('SYNC_FULL_LOOKBACK_DAYS', 365),
        'initial_lookback_days' => (int) env('SYNC_INITIAL_LOOKBACK_DAYS', 30),
        'initial_lookahead_days' => (int) env('SYNC_INITIAL_LOOKAHEAD_DAYS', 30),
        'incremental_schedule_cron' => env('SYNC_INCREMENTAL_SCHEDULE_CRON', '*/5 * * * *'),
        'max_events_per_page' => (int) env('SYNC_MAX_EVENTS_PER_PAGE', 200),
        'redis_lock_seconds' => (int) env('SYNC_REDIS_LOCK_SECONDS', 60),
        'stale_job_seconds' => (int) env('SYNC_STALE_JOB_SECONDS', 300),
    ],

    'reconciliation' => [
        'scheduler_enabled' => $parseBoolean(env('RECONCILIATION_SCHEDULER_ENABLED', 'false'), false),
        'scheduler_interval_minutes' => max(1, (int) env('RECONCILIATION_SCHEDULER_INTERVAL_MINUTES', 15)),
        'batch_size' => max(1, min(500, (int) env('RECONCILIATION_BATCH_SIZE', 500))),
        'auto_repair_enabled' => $parseBoolean(env('RECONCILIATION_AUTO_REPAIR_ENABLED', 'false'), false),
        'stale_processing_minutes' => max(1, (int) env('RECONCILIATION_STALE_PROCESSING_MINUTES', 30)),
        'auto_repair_codes' => $parseCsv(env('RECONCILIATION_AUTO_REPAIR_CODES'), ['failed_operation', 'graph_payload_limited']),
        'manual_only_codes' => $parseCsv(env('RECONCILIATION_MANUAL_ONLY_CODES'), [
            'missing_graph_link',
            'event_soft_deleted_but_link_active',
            'completed_job_without_graph_link',
        ]),
    ],

    'entra_organization' => [
        'auto_resolution_enabled' => $parseBoolean(env('ENTRA_ORG_AUTO_RESOLUTION_ENABLED', 'true'), true),
        'resolution_cache_seconds' => (int) env('ENTRA_ORG_RESOLUTION_CACHE_SECONDS', 3600),
        'group_classification_rules' => $parseGroupClassificationRules(),
    ],

];
