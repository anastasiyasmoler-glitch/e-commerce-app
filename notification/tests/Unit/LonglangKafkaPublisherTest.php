<?php

namespace Tests\Unit;

use App\Kafka\LonglangKafkaPublisher;
use Ecommerce\KafkaConsume\KafkaEventEnvelope;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LonglangKafkaPublisherTest extends TestCase
{
    #[Test]
    public function stamp_helper_matches_publisher_contract(): void
    {
        $stamped = KafkaEventEnvelope::stamp([
            'event' => 'order.confirmed',
            'recipient' => 'user@example.com',
            'notification_log_id' => '507f1f77bcf86cd799439011',
        ]);

        $this->assertIsString($stamped['event_id'] ?? null);
        $this->assertNotSame('', $stamped['event_id'] ?? '');
        $this->assertArrayHasKey('occurred_at', $stamped);
        $this->assertArrayHasKey('schema_version', $stamped);

        $publisher = new LonglangKafkaPublisher;
        $this->assertInstanceOf(LonglangKafkaPublisher::class, $publisher);
    }
}
