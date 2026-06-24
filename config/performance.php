<?php

return [
    'profiling' => [
        'enabled' => env('PERFORMANCE_PROFILING_ENABLED', env('APP_ENV', 'production') === 'local'),
        'slow_query_thresholds_ms' => [100, 250, 500],
        'max_logged_sql_length' => 1200,
    ],
];
