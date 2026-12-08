<?php

namespace App\Kafka;

use App\Contracts\KafkaPublisherInterface;
use Ecommerce\KafkaConsume\SharedKafkaProducer;
use JsonException;

class LonglangKafkaPublisher implements KafkaPublisherInterface
{
    private ?SharedKafkaProducer $producer = null;

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws JsonException
     */
    public function publish(string $topic, array $body): void
    {
        $key = (string) ($body['notification_log_id'] ?? $body['event'] ?? $topic);
        $this->producer()->send($topic, json_encode($body, JSON_THROW_ON_ERROR), $key);
    }

    public function close(): void
    {
        $this->producer = null;
    }

    private function producer(): SharedKafkaProducer
    {
        if ($this->producer === null) {
            $this->producer = new SharedKafkaProducer(config('kafka'));
        }

        return $this->producer;
    }
}
