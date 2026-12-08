<?php

namespace App\Kafka;

use Ecommerce\KafkaConsume\Concerns\AppliesKafkaProducerTimeouts;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaSasl;
use Ecommerce\KafkaPublish\KafkaEventPartitionKey;
use JsonException;
use longlang\phpkafka\Producer\Producer;
use longlang\phpkafka\Producer\ProducerConfig;

/**
 * Publishes to Kafka topics (topic column = Kafka topic name in this monorepo).
 */
class LonglangKafkaPublisher
{
    use AppliesKafkaProducerTimeouts;
    use AppliesKafkaSasl;

    private ?Producer $producer = null;

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws JsonException
     */
    public function publish(string $topic, array $body, ?string $key = null): void
    {
        $producer = $this->producer();

        $messageKey = $key ?? KafkaEventPartitionKey::for($topic, $body) ?? $topic;
        $producer->send($topic, json_encode($body, JSON_THROW_ON_ERROR), $messageKey);
    }

    public function close(): void
    {
        if ($this->producer === null) {
            return;
        }

        $this->producer->close();
        $this->producer = null;
    }

    private function producer(): Producer
    {
        if ($this->producer !== null) {
            return $this->producer;
        }

        $config = new ProducerConfig;
        $config->setBootstrapServer((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setAcks(-1);
        $this->applyKafkaSasl($config);
        $this->applyKafkaProducerTimeouts($config);

        $this->producer = new Producer($config);

        return $this->producer;
    }
}
