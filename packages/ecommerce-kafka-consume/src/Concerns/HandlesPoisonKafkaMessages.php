<?php

namespace Ecommerce\KafkaConsume\Concerns;

use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Ecommerce\KafkaConsume\ReliableKafkaMessageRunner;
use longlang\phpkafka\Consumer\ConsumeMessage;
use Throwable;

trait HandlesPoisonKafkaMessages
{
    /**
     * @throws Throwable when retries are exhausted and DLQ publish is disabled
     */
    protected function runKafkaHandlerWithRetries(ConsumeMessage $message, callable $handler, DeadLetterPublisher $dlq): bool
    {
        try {
            (new ReliableKafkaMessageRunner)->run($handler);

            return true;
        } catch (Throwable $exception) {
            if ($dlq->isEnabled()) {
                $dlq->publish($message, $exception);

                return true;
            }

            throw $exception;
        }
    }
}