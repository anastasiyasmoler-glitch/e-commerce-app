<?php

namespace Ecommerce\KafkaConsume\Tests;

use Ecommerce\KafkaConsume\KafkaEventEnvelope;
use PHPUnit\Framework\TestCase;

class KafkaEventEnvelopeTest extends TestCase
{
    public function test_stamp_adds_defaults_without_overwriting(): void
    {
        $stamped = KafkaEventEnvelope::stamp([
            'event_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'occurred_at' => '2026-01-01T00:00:00Z',
            'order_id' => 1,
        ]);

        $this->assertSame('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $stamped['event_id']);
        $this->assertSame('2026-01-01T00:00:00Z', $stamped['occurred_at']);
        $this->assertSame(KafkaEventEnvelope::DEFAULT_SCHEMA_VERSION, $stamped['schema_version']);
    }

    public function test_stamp_strips_trace_headers(): void
    {
        $stamped = KafkaEventEnvelope::stamp([
            'order_id' => 1,
            'traceparent' => '00-abc-def-01',
            'tracestate' => 'vendor=test',
        ]);

        $this->assertArrayNotHasKey('traceparent', $stamped);
        $this->assertArrayNotHasKey('tracestate', $stamped);
    }
}
