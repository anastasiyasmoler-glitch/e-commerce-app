<?php

namespace Ecommerce\KafkaConsume\Concerns;

use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\Consumer;
use longlang\phpkafka\Consumer\ConsumerConfig;
use ReflectionProperty;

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

                return;
            }

            $this->discardPendingKafkaFetchBatch($consumer);
        });

        $consumer->start();
    }

    /**
     * phpkafka ack() advances an internal per-partition counter; do not process the
     * rest of a failed fetch batch or offsets can skip unconsumed records (MESS-26).
     */
    protected function discardPendingKafkaFetchBatch(Consumer $consumer): void
    {
        $pendingMessages = new ReflectionProperty(Consumer::class, 'messages');
        $pendingMessages->setAccessible(true);
        $pendingMessages->setValue($consumer, []);
    }
}
