<?php

namespace Tests\Unit;

use App\Kafka\ArrayKafkaPublisher;
use App\Kafka\LonglangKafkaPublisher;
use App\Models\OutboxMessage;
use App\Repositories\EloquentOutboxMessageRepository;
use App\Services\OutboxPublisherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutboxPublisherServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_flush_marks_messages_published_after_broker_send(): void
    {
        $broker = new ArrayKafkaPublisher;
        OutboxMessage::query()->create([
            'topic' => 'order.created',
            'payload' => ['order_id' => 1],
            'key' => '1',
        ]);

        $service = new OutboxPublisherService(
            new EloquentOutboxMessageRepository,
            $this->fakeBroker($broker),
        );

        $this->assertSame(1, $service->flush('worker-1'));
        $this->assertNotNull(OutboxMessage::query()->first()?->published_at);
        $this->assertSame('order.created', $broker->messages[0]['topic']);
    }

    public function test_flush_applies_backoff_when_broker_fails(): void
    {
        $message = OutboxMessage::query()->create([
            'topic' => 'order.paid',
            'payload' => ['order_id' => 2],
            'key' => '2',
        ]);

        $failingBroker = new class extends LonglangKafkaPublisher
        {
            public function __construct() {}

            public function publish(string $topic, array $body, ?string $partitionKey = null): void
            {
                throw new \RuntimeException('broker down');
            }
        };

        $service = new OutboxPublisherService(
            new EloquentOutboxMessageRepository,
            $failingBroker,
        );

        $this->assertSame(0, $service->flush('worker-1'));

        $message->refresh();
        $this->assertNull($message->published_at);
        $this->assertSame(1, $message->attempts);
        $this->assertSame('broker down', $message->last_error);
        $this->assertNotNull($message->locked_until);
        $this->assertTrue($message->locked_until->isFuture());
    }

    public function test_flush_skips_dead_row_and_publishes_next(): void
    {
        $broker = new ArrayKafkaPublisher;

        OutboxMessage::query()->create([
            'topic' => 'order.payment_failed',
            'payload' => ['order_id' => 1],
            'key' => '1',
            'attempts' => 5,
            'dead_at' => now(),
        ]);

        OutboxMessage::query()->create([
            'topic' => 'order.paid',
            'payload' => ['order_id' => 2],
            'key' => '2',
        ]);

        $service = new OutboxPublisherService(
            new EloquentOutboxMessageRepository,
            $this->fakeBroker($broker),
        );

        $this->assertSame(1, $service->flush('worker-1'));
        $this->assertSame('order.paid', $broker->messages[0]['topic']);
    }

    private function fakeBroker(ArrayKafkaPublisher $array): LonglangKafkaPublisher
    {
        return new class($array) extends LonglangKafkaPublisher
        {
            public function __construct(private readonly ArrayKafkaPublisher $inner)
            {
            }

            public function publish(string $topic, array $body, ?string $partitionKey = null): void
            {
                $this->inner->publish($topic, $body);
            }
        };
    }
}