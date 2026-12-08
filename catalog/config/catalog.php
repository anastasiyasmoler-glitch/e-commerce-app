<?php

declare(strict_types=1);

return [
    /*
     * Public REST throttle (middleware throttle:catalog-api). Align default with Search
     * SEARCH_RATE_LIMIT_PER_MINUTE (120) unless overridden per environment.
     */
    'rate_limit_per_minute' => (int) env('CATALOG_RATE_LIMIT_PER_MINUTE', 120),

    'allow_demo_reset' => ! filter_var(env('COMPOSE_RELEASE', false), FILTER_VALIDATE_BOOLEAN),
];
