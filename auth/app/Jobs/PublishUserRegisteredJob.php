<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\Kafka\KafkaPublisherInterface;
use Ecommerce\KafkaConsume\KafkaEventEnvelope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class PublishUserRegisteredJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [1, 5, 15, 60, 300];

    public function __construct(
        public int $userId,
        public string $email,
        public string $name,
    ) {}

    public function handle(KafkaPublisherInterface $publisher): void
    {
        $topic = (string) config('kafka.user_registered_topic');

        $publisher->publish($topic, KafkaEventEnvelope::stamp([
            'event' => 'user.registered',
            'user_id' => $this->userId,
            'email' => $this->email,
            'name' => $this->name,
        ]));
    }
}
