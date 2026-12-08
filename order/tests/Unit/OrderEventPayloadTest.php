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
}
