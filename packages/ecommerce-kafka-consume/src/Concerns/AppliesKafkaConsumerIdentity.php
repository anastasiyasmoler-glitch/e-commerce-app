<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Consumer\ConsumerConfig;

trait AppliesKafkaConsumerIdentity
{
    protected function applyKafkaConsumerInstanceId(ConsumerConfig $config): void
    {
        $instanceId = config('kafka.consumer_instance_id');

        if (! is_string($instanceId) || trim($instanceId) === '') {
            return;
        }

        $config->setGroupInstanceId(trim($instanceId));
    }
}