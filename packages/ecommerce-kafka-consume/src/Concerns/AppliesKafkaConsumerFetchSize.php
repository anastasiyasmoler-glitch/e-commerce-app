<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Consumer\ConsumerConfig;

/**
 * Shrinks fetch batches to reduce phpkafka offset-counter skew on multi-record fetches (MESS-26).
 */
trait AppliesKafkaConsumerFetchSize
{
    protected function applyKafkaConsumerFetchSize(ConsumerConfig $config, string $configKey = 'kafka'): void
    {
        $consumer = config($configKey.'.consumer', []);

        if (! is_array($consumer)) {
            return;
        }

        if (array_key_exists('max_bytes', $consumer)) {
            $config->setMaxBytes((int) $consumer['max_bytes']);
        }

        if (array_key_exists('max_wait_ms', $consumer)) {
            $config->setMaxWait((int) $consumer['max_wait_ms']);
        }
    }
}
