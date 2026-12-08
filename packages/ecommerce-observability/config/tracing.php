<?php

return [
    'endpoint' => env('OTEL_EXPORTER_OTLP_ENDPOINT', ''),
    'service_name' => env('OTEL_SERVICE_NAME', 'app'),
    'sync_export' => filter_var(env('OTEL_SYNC_EXPORT', false), FILTER_VALIDATE_BOOLEAN),
];