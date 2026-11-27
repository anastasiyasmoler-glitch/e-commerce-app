<?php

return [
    'producer' => [
        'connect_timeout' => (float) env('KAFKA_PRODUCER_CONNECT_TIMEOUT', 3.0),
        'send_timeout' => (float) env('KAFKA_PRODUCER_SEND_TIMEOUT', 5.0),
        'recv_timeout' => (float) env('KAFKA_PRODUCER_RECV_TIMEOUT', 5.0),
    ],
    'brokers' => env('KAFKA_BROKERS', 'kafka:9092'),
    'sasl' => [
        'enabled' => filter_var(env('KAFKA_SASL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'username' => env('KAFKA_SASL_USERNAME', 'ecommerce'),
        'password' => env('KAFKA_SASL_PASSWORD', ''),
    ],
    'consumer_group' => env('KAFKA_CONSUMER_GROUP', 'recommendation-service-group'),
    'consumer_instance_id' => env('KAFKA_CONSUMER_INSTANCE_ID'),
    'consumer_handler' => [
        'max_attempts' => (int) env('KAFKA_CONSUMER_HANDLER_MAX_ATTEMPTS', 10),
        'backoff_base_ms' => (int) env('KAFKA_CONSUMER_HANDLER_BACKOFF_BASE_MS', 500),
    ],
    'consumer' => [
        'session_timeout_ms' => (int) env('KAFKA_CONSUMER_SESSION_TIMEOUT_MS', 90_000),
        'max_poll_interval_ms' => (int) env('KAFKA_CONSUMER_MAX_POLL_INTERVAL_MS', 600_000),
    ],
    'dlq' => [
        'enabled' => filter_var(env('KAFKA_DLQ_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'topic' => env('KAFKA_DLQ_TOPIC', 'recommendation.consumer.dlq'),
    ],
    'consume_topics' => [
        'product.created',
        'product.updated',
        'product.deleted',
        'product.published',
        'product.unpublished',
        'stock.changed',
    ],
];
