<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Support\KafkaEventEnvelope;
use App\Support\OrderEventPayload;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderEventPayloadTest extends TestCase
{
    #[Test]
    public function notification_fields_include_order_id_email_and_envelope(): void
    {
        $order = new Order([
            'user_email' => 'buyer@example.com',
        ]);
        $order->forceFill(['id' => 42]);

        $body = OrderEventPayload::notificationFields($order, [
            'total_cents' => 1999,
            'currency' => 'USD',
        ]);
        $payload = KafkaEventEnvelope::stamp($body);

        $this->assertSame(42, $payload['order_id']);
        $this->assertSame('buyer@example.com', $payload['email']);
        $this->assertSame(1999, $payload['total_cents']);
        $this->assertSame('USD', $payload['currency']);
        $this->assertArrayNotHasKey('traceparent', $payload);
        $this->assertIsString($payload['event_id'] ?? null);
        $this->assertNotSame('', $payload['event_id'] ?? '');
        $this->assertArrayHasKey('occurred_at', $payload);
        $this->assertArrayHasKey('schema_version', $payload);
    }

    #[Test]
    public function stock_inventory_message_lists_line_items(): void
    {
        $order = new Order(['user_email' => 'buyer@example.com']);
        $order->forceFill(['id' => 3]);
        $order->setRelation('items', collect([
            (object) ['product_id' => 7, 'store_id' => 2, 'quantity' => 3],
        ]));

        $message = OrderEventPayload::stockInventoryMessage($order);

        $this->assertSame(3, $message['order_id']);
        $this->assertSame([
            ['product_id' => 7, 'store_id' => 2, 'quantity' => 3],
        ], $message['items']);
    }
}
