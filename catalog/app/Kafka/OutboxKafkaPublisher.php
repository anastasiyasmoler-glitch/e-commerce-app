<?php

declare(strict_types=1);

namespace App\Kafka;

use App\Contracts\KafkaPublisherInterface;
use App\Repositories\Contracts\OutboxMessageRepositoryInterface;
use App\Support\KafkaEventEnvelope;
use Ecommerce\KafkaPublish\KafkaEventPartitionKey;
use Illuminate\Support\Facades\DB;

class OutboxKafkaPublisher implements KafkaPublisherInterface
{
    public function __construct(
        private readonly OutboxMessageRepositoryInterface $outbox,
    ) {}

    /**
     * @param  array<string, mixed>  $body
     */
    public function publish(string $topic, array $body, ?string $partitionKey = null): void
    {
        $body = KafkaEventEnvelope::stamp($body);
        $key = $partitionKey ?? KafkaEventPartitionKey::for($topic, $body);

        DB::afterCommit(function () use ($topic, $body, $key): void {
            $this->outbox->enqueue($topic, $body, $key);
        });
    }
}
