<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Config\CommonConfig;
use longlang\phpkafka\Sasl\PlainSasl;
use RuntimeException;

trait AppliesKafkaSasl
{
    protected function applyKafkaSasl(CommonConfig $config, string $configKey = 'kafka'): void
    {
        $sasl = config("{$configKey}.sasl", []);

        if (! is_array($sasl) || ! ($sasl['enabled'] ?? false)) {
            return;
        }

        $username = (string) ($sasl['username'] ?? '');
        $password = (string) ($sasl['password'] ?? '');

        if ($username === '' || $password === '') {
            throw new RuntimeException('Kafka SASL is enabled but KAFKA_SASL_USERNAME or KAFKA_SASL_PASSWORD is missing.');
        }

        $config->setSasl([
            'username' => $username,
            'password' => $password,
            'type' => PlainSasl::class,
        ]);
    }
}
