<?php

return [

    'producer' => [
        'connect_timeout' => (float) env('KAFKA_PRODUCER_CONNECT_TIMEOUT', 3.0),
        'send_timeout' => (float) env('KAFKA_PRODUCER_SEND_TIMEOUT', 5.0),
        'recv_timeout' => (float) env('KAFKA_PRODUCER_RECV_TIMEOUT', 5.0),
        'produce_retry' => (int) env('KAFKA_PRODUCER_RETRY', 3),
        'produce_retry_sleep' => (float) env('KAFKA_PRODUCER_RETRY_SLEEP', 0.1),
    ],

    'brokers' => env('KAFKA_BROKERS', 'kafka:9092'),
    'sasl' => [
        'enabled' => filter_var(env('KAFKA_SASL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'username' => env('KAFKA_SASL_USERNAME', 'ecommerce'),
        'password' => env('KAFKA_SASL_PASSWORD', ''),
    ],

    'consumer_group' => env('KAFKA_CONSUMER_GROUP', 'notification-service-group'),
    'consumer_instance_id' => env('KAFKA_CONSUMER_INSTANCE_ID'),
    'consumer_handler' => [
        'max_attempts' => (int) env('KAFKA_CONSUMER_HANDLER_MAX_ATTEMPTS', 10),
        'backoff_base_ms' => (int) env('KAFKA_CONSUMER_HANDLER_BACKOFF_BASE_MS', 500),
    ],
    'consumer' => [
        'session_timeout_ms' => (int) env('KAFKA_CONSUMER_SESSION_TIMEOUT_MS', 60_000),
        'max_poll_interval_ms' => (int) env('KAFKA_CONSUMER_MAX_POLL_INTERVAL_MS', 300_000),
        'max_bytes' => (int) env('KAFKA_CONSUMER_MAX_BYTES', 16_384),
        'max_wait_ms' => (int) env('KAFKA_CONSUMER_MAX_WAIT_MS', 200),
    ],
    'dlq' => [
        'enabled' => filter_var(env('KAFKA_DLQ_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'topic' => env('KAFKA_DLQ_TOPIC', 'notifications.dlq'),
    ],

    'consumer_poison_dlq' => [
        'enabled' => filter_var(env('KAFKA_CONSUMER_DLQ_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'topic' => env('KAFKA_CONSUMER_DLQ_TOPIC', 'notifications.consumer.dlq'),
    ],

    'topics' => [
        'user.registered',
        'order.paid',
        'order.confirmed',
        'order.cancelled',
        'order.payment_failed',
        'order.shipped',
        'order.completed',
    ],

    'max_attempts' => (int) env('KAFKA_MAX_ATTEMPTS', 3),

    'backoff_base_ms' => (int) env('KAFKA_BACKOFF_BASE_MS', 200),

];
