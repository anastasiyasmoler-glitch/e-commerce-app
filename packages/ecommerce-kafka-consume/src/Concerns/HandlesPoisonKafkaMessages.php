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
        $maxAttempts = (int) config('kafka.consumer_handler.max_attempts', 10);
        $backoffBaseMs = (int) config('kafka.consumer_handler.backoff_base_ms', 500);

        try {
            (new ReliableKafkaMessageRunner(
                maxAttempts: max(1, $maxAttempts),
                baseBackoffMicroseconds: max(1, $backoffBaseMs) * 1000,
            ))->run($handler);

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
