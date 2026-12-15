<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Consumer\ConsumerConfig;

trait AppliesKafkaConsumerSession
{
    protected function applyKafkaConsumerSession(ConsumerConfig $config, string $configKey = 'kafka'): void
    {
        $consumer = config($configKey.'.consumer', []);

        if (! is_array($consumer)) {
            return;
        }

        if (array_key_exists('session_timeout_ms', $consumer)) {
            // phpkafka multiplies session timeout by 1000 when joining the group (value is in seconds).
            $config->setSessionTimeout((float) $consumer['session_timeout_ms'] / 1000);
        }

        if (
            array_key_exists('max_poll_interval_ms', $consumer)
            && method_exists($config, 'setMaxPollInterval')
        ) {
            $config->setMaxPollInterval((float) $consumer['max_poll_interval_ms']);
        }
    }
}
