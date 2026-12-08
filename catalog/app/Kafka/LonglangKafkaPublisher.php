<?php

declare(strict_types=1);

namespace App\Kafka;

use App\Contracts\KafkaPublisherInterface;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaProducerTimeouts;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaSasl;
use Ecommerce\KafkaPublish\KafkaEventPartitionKey;
use JsonException;
use longlang\phpkafka\Producer\Producer;
use longlang\phpkafka\Producer\ProducerConfig;

class LonglangKafkaPublisher implements KafkaPublisherInterface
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
    public function publish(string $topic, array $body, ?string $partitionKey = null): void
    {
        $producer = $this->producer();

        $key = $partitionKey ?? KafkaEventPartitionKey::for($topic, $body) ?? $topic;
        $producer->send($topic, json_encode($body, JSON_THROW_ON_ERROR), $key);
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
        $this->applyKafkaProducerTimeouts($config);
        $this->applyKafkaSasl($config);

        $this->producer = new Producer($config);

        return $this->producer;
    }
}
