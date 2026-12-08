<?php

namespace Tests\Unit;

use App\Kafka\ArrayKafkaPublisher;
use App\Kafka\LonglangKafkaPublisher;
use App\Kafka\OutboxKafkaPublisher;
use App\Models\OutboxMessage;
use App\Repositories\EloquentOutboxMessageRepository;
use App\Services\OutboxPublisherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class OutboxPublisherServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_outbox_enqueue_is_skipped_when_transaction_rolls_back(): void
    {
        $publisher = new OutboxKafkaPublisher(new EloquentOutboxMessageRepository);

        try {
            DB::transaction(function () use ($publisher): void {
                $publisher->publish('product.created', ['id' => 99]);
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }

        $this->assertDatabaseMissing('outbox_messages', [
            'topic' => 'product.created',
        ]);
    }

    public function test_outbox_publisher_writes_rows_instead_of_kafka(): void
    {
        $publisher = new OutboxKafkaPublisher(new EloquentOutboxMessageRepository);
        $publisher->publish('product.created', ['id' => 7]);

        $this->assertDatabaseHas('outbox_messages', [
            'topic' => 'product.created',
            'key' => '7',
            'published_at' => null,
        ]);
    }

    public function test_flush_marks_messages_published_after_broker_send(): void
    {
        $broker = new ArrayKafkaPublisher;
        OutboxMessage::query()->create([
            'topic' => 'stock.changed',
            'payload' => ['product_id' => 1],
        ]);

        $service = new OutboxPublisherService(
            new EloquentOutboxMessageRepository,
            $this->fakeBroker($broker),
        );

        $this->assertSame(1, $service->flush());
        $this->assertNotNull(OutboxMessage::query()->first()?->published_at);
        $this->assertSame('stock.changed', $broker->messages[0]['topic']);
    }

    public function test_flush_applies_backoff_when_broker_fails(): void
    {
        $message = OutboxMessage::query()->create([
            'topic' => 'product.updated',
            'payload' => ['id' => 2],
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

        $this->assertSame(0, $service->flush());

        $message->refresh();
        $this->assertNull($message->published_at);
        $this->assertSame(1, $message->attempts);
        $this->assertSame('broker down', $message->last_error);
        $this->assertNotNull($message->locked_until);
        $this->assertTrue($message->locked_until->isFuture());
    }

    public function test_flush_marks_message_dead_after_max_attempts(): void
    {
        config(['kafka.outbox.max_attempts' => 1]);

        $message = OutboxMessage::query()->create([
            'topic' => 'product.created',
            'payload' => ['id' => 9],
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

        $this->assertSame(0, $service->flush());
        $this->assertSame(0, $service->flush());

        $message->refresh();
        $this->assertNotNull($message->dead_at);
        $this->assertSame(1, $message->attempts);
    }

    private function fakeBroker(ArrayKafkaPublisher $array): LonglangKafkaPublisher
    {
        return new class($array) extends LonglangKafkaPublisher
        {
            public function __construct(private readonly ArrayKafkaPublisher $inner)
            {
                // Skip parent Kafka wiring in tests.
            }

            public function publish(string $topic, array $body, ?string $partitionKey = null): void
            {
                $this->inner->publish($topic, $body, $partitionKey);
            }
        };
    }
}
