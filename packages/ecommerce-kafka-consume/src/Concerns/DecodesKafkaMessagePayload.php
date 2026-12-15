<?php

namespace Ecommerce\KafkaConsume\Concerns;

use Ecommerce\KafkaConsume\DeadLetterPublisher;
use InvalidArgumentException;
use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;

trait DecodesKafkaMessagePayload
{
    /**
     * @return array<string, mixed>|null decoded payload, or null when decode failed (DLQ may have been used)
     */
    protected function decodeKafkaObjectPayload(ConsumeMessage $message, DeadLetterPublisher $dlq): ?array
    {
        try {
            $decoded = json_decode((string) $message->getValue(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error('Invalid JSON: '.$exception->getMessage());

            if ($dlq->isEnabled()) {
                $dlq->publish($message, $exception);
            }

            return null;
        }

        if (! is_array($decoded)) {
            $exception = new InvalidArgumentException('Kafka payload is not a JSON object.');
            $this->error($exception->getMessage());

            if ($dlq->isEnabled()) {
                $dlq->publish($message, $exception);
            }

            return null;
        }

        return $decoded;
    }

    protected function shouldCommitAfterDecodeFailure(DeadLetterPublisher $dlq): bool
    {
        return $dlq->isEnabled();
    }
}
