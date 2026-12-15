<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Producer\ProducerConfig;

trait AppliesKafkaProducerTimeouts
{
    protected function applyKafkaProducerTimeouts(ProducerConfig $config, string $configKey = 'kafka'): void
    {
        $producer = config($configKey.'.producer', []);

        if (! is_array($producer)) {
            return;
        }

        if (array_key_exists('connect_timeout', $producer)) {
            $config->setConnectTimeout((float) $producer['connect_timeout']);
        }

        if (array_key_exists('send_timeout', $producer)) {
            $config->setSendTimeout((float) $producer['send_timeout']);
        }

        if (array_key_exists('recv_timeout', $producer)) {
            $config->setRecvTimeout((float) $producer['recv_timeout']);
        }

        if (array_key_exists('produce_retry', $producer)) {
            $config->setProduceRetry((int) $producer['produce_retry']);
        }

        if (array_key_exists('produce_retry_sleep', $producer)) {
            $config->setProduceRetrySleep((float) $producer['produce_retry_sleep']);
        }
    }
}
