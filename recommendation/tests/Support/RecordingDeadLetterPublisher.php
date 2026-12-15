<?php

namespace Tests\Support;

use Ecommerce\KafkaConsume\DeadLetterPublisher;
use longlang\phpkafka\Consumer\ConsumeMessage;
use Throwable;

class RecordingDeadLetterPublisher extends DeadLetterPublisher
{
    public int $publishCount = 0;

    public ?ConsumeMessage $lastMessage = null;

    public ?Throwable $lastError = null;

    public function __construct(bool $enabled = true, string $topic = 'recommendation.consumer.dlq')
    {
        parent::__construct([
            'dlq' => [
                'enabled' => $enabled,
                'topic' => $topic,
            ],
            'brokers' => 'kafka:9092',
        ]);
    }

    public function publish(ConsumeMessage $message, Throwable $error): void
    {
        $this->publishCount++;
        $this->lastMessage = $message;
        $this->lastError = $error;
    }
}
