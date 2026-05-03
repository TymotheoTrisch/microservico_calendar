<?php

$forcedEnvironment = [
    'APP_ENV' => 'testing',
    'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    'APP_DEBUG' => 'true',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'SESSION_DRIVER' => 'array',
    'MAIL_MAILER' => 'array',
    'MICROSOFT_GRAPH_TENANT_ID' => 'test-tenant',
    'MICROSOFT_GRAPH_CLIENT_ID' => 'test-client',
    'MICROSOFT_GRAPH_CLIENT_SECRET' => 'test-secret',
];

foreach ($forcedEnvironment as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
