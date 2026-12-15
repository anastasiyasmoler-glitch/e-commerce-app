<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default order currency
    |--------------------------------------------------------------------------
    |
    | Client cannot set currency on create; all new orders use this ISO 4217 code.
    |
    */

    'default_currency' => env('ORDER_DEFAULT_CURRENCY', 'USD'),

    'limits' => [
        'max_line_items' => (int) env('ORDER_MAX_LINE_ITEMS', 100),
        'max_quantity_per_line' => (int) env('ORDER_MAX_QUANTITY_PER_LINE', 999),
        /** Order total in minor units (cents); guards DB integer range and checkout abuse. */
        'max_total_cents' => (int) env('ORDER_MAX_TOTAL_CENTS', 100_000_000),
        /** Reject order.created outbox payloads larger than this (Kafka message.max.bytes ~1MB). */
        'max_outbox_payload_bytes' => (int) env('ORDER_MAX_OUTBOX_PAYLOAD_BYTES', 900_000),
    ],

    'saga' => [
        'stale_minutes' => [
            'created' => (int) env('ORDER_STALE_CREATED_MINUTES', 30),
            'stock_reserved' => (int) env('ORDER_STALE_STOCK_RESERVED_MINUTES', 30),
            'payment_pending' => (int) env('ORDER_STALE_PAYMENT_PENDING_MINUTES', 60),
        ],
    ],

    'outbox' => [
        'max_attempts' => (int) env('ORDER_OUTBOX_MAX_ATTEMPTS', 25),
        'retry_base_seconds' => (float) env('ORDER_OUTBOX_RETRY_BASE_SECONDS', 0.5),
    ],

    'rate_limits' => [
        'create_per_minute' => (int) env('ORDER_CREATE_PER_MINUTE', 30),
    ],

];
