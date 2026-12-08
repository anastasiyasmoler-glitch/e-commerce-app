<?php

namespace Ecommerce\KafkaConsume;

use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use Throwable;

class DeadLetterPublisher
{
    private ?SharedKafkaProducer $producer = null;

    /**
     * @param  array<string, mixed>  $kafkaConfig
     */
    public function __construct(
        private readonly array $kafkaConfig,
    ) {}

    public function isEnabled(): bool
    {
        $dlq = $this->kafkaConfig['dlq'] ?? [];

        return is_array($dlq)
            && filter_var($dlq['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && is_string($dlq['topic'] ?? null)
            && $dlq['topic'] !== '';
    }

    /**
     * @throws JsonException
     */
    public function publish(ConsumeMessage $message, Throwable $error): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $dlqTopic = (string) $this->kafkaConfig['dlq']['topic'];
        $body = [
            'source_topic' => $message->getTopic(),
            'partition' => $message->getPartition(),
            'key' => $message->getKey(),
            'value' => (string) $message->getValue(),
            'error' => $error->getMessage(),
            'failed_at' => gmdate('c'),
        ];

        $this->producer()->send(
            $dlqTopic,
            json_encode($body, JSON_THROW_ON_ERROR),
            (string) $message->getTopic(),
        );
    }

    private function producer(): SharedKafkaProducer
    {
        if ($this->producer === null) {
            $this->producer = new SharedKafkaProducer($this->kafkaConfig);
        }

        return $this->producer;
    }
}
