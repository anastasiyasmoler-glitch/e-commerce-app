<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Consumer\ConsumerConfig;

trait AppliesKafkaConsumerIdentity
{
    /**
     * Static group.instance.id prevents horizontal consumer scale-out; intentionally unused.
     */
    protected function applyKafkaConsumerInstanceId(ConsumerConfig $config): void
    {
        unset($config);
    }
}
