<?php

return [

    'brokers' => env('KAFKA_BROKERS', 'kafka:9092'),
    'sasl' => [
        'enabled' => filter_var(env('KAFKA_SASL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'username' => env('KAFKA_SASL_USERNAME', 'ecommerce'),
        'password' => env('KAFKA_SASL_PASSWORD', ''),
    ],

    'user_registered_topic' => env('KAFKA_USER_REGISTERED_TOPIC', 'user.registered'),

];
