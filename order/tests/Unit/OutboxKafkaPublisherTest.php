<?php

namespace Tests\Unit;

use App\Kafka\OutboxKafkaPublisher;
use App\Models\OutboxMessage;
use App\Repositories\EloquentOutboxMessageRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OutboxKafkaPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_enqueue_stamps_envelope_once_for_relay(): void
    {
        DB::transaction(function (): void {
            $publisher = new OutboxKafkaPublisher(new EloquentOutboxMessageRepository);
            $publisher->publish('order.created', [
                'order_id' => 11,
                'email' => 'buyer@example.com',
            ]);
        });

        $row = OutboxMessage::query()->first();
        $this->assertNotNull($row);
        $payload = $row->payload;
        $this->assertIsString($payload['event_id'] ?? null);
        $this->assertNotSame('', $payload['event_id'] ?? '');
        $this->assertArrayHasKey('occurred_at', $payload);
        $this->assertArrayHasKey('schema_version', $payload);
    }
}
