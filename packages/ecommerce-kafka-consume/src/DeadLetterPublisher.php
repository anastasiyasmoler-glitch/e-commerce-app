<?php

namespace Ecommerce\KafkaConsume;

use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Producer\Producer;
use longlang\phpkafka\Producer\ProducerConfig;
use RuntimeException;
use Throwable;

final class DeadLetterPublisher
{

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

        $config = new ProducerConfig;
        $config->setBootstrapServer((string) ($this->kafkaConfig['brokers'] ?? 'kafka:9092'));
        $config->setUpdateBrokers(true);
        $config->setAcks(-1);
        $this->applyProducerTimeouts($config);
        $this->applySasl($config);

        $producer = new Producer($config);

        try {
            $producer->send($dlqTopic, json_encode($body, JSON_THROW_ON_ERROR), (string) $message->getTopic());
        } finally {
            $producer->close();
        }
    }

    private function applyProducerTimeouts(ProducerConfig $config): void
    {
        $producer = $this->kafkaConfig['producer'] ?? [];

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
    }

    private function applySasl(ProducerConfig $config): void
    {
        $sasl = $this->kafkaConfig['sasl'] ?? [];

        if (! is_array($sasl) || ! ($sasl['enabled'] ?? false)) {
            return;
        }

        $username = (string) ($sasl['username'] ?? '');
        $password = (string) ($sasl['password'] ?? '');

        if ($username === '' || $password === '') {
            throw new RuntimeException('Kafka SASL is enabled but credentials are missing for DLQ publish.');
        }

        $config->setSasl([
            'username' => $username,
            'password' => $password,
        ]);
    }
}