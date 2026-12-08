<?php

declare(strict_types=1);

return [
    'endpoint' => env('TRACING_OTLP_ENDPOINT', ''),
    'service_name' => env('TRACING_SERVICE_NAME', env('APP_NAME', 'app')),
    /*
     * When false, spans are collected but not exported over HTTP during the request
     * lifecycle (avoids blocking OTLP POST on every HTTP response). Default off in dev.
     */
    'sync_export' => filter_var(env('TRACING_SYNC_EXPORT', false), FILTER_VALIDATE_BOOL),
];