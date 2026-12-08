<?php

declare(strict_types=1);

namespace App\Kafka;

use App\Contracts\Kafka\KafkaPublisherInterface;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaSasl;
use Ecommerce\KafkaPublish\KafkaEventPartitionKey;
use JsonException;
use longlang\phpkafka\Producer\Producer;
use longlang\phpkafka\Producer\ProducerConfig;

class LonglangKafkaPublisher implements KafkaPublisherInterface
{
    use AppliesKafkaSasl;

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws JsonException
     */
    public function publish(string $topic, array $body): void
    {
        $config = new ProducerConfig;
        $config->setBootstrapServer((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setAcks(-1);
        $this->applyKafkaSasl($config);

        $producer = new Producer($config);

        try {
            $key = KafkaEventPartitionKey::for($topic, $body)
                ?? (string) ($body['email'] ?? $topic);

            $producer->send(
                $topic,
                json_encode($body, JSON_THROW_ON_ERROR),
                $key,
            );
        } finally {
            $producer->close();
        }
    }
}
