<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\Consumer;
use longlang\phpkafka\Consumer\ConsumerConfig;

trait ManualCommitKafkaConsume
{
    use AppliesKafkaSasl;

    /**
     * @param  callable(ConsumeMessage): bool  $onMessage  Return true to commit offset after successful handling.
     */
    protected function startKafkaConsumer(ConsumerConfig $config, callable $onMessage): void
    {
        $this->applyKafkaSasl($config);
        $config->setAutoCommit(false);

        $consumer = null;
        $consumer = new Consumer($config, function (ConsumeMessage $message) use (&$consumer, $onMessage): void {
            if ($onMessage($message)) {
                $consumer->ack($message);
            }
        });

        $consumer->start();
    }
}