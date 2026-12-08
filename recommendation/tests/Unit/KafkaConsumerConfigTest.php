<?php

namespace Tests\Unit;

use Tests\TestCase;

class KafkaConsumerConfigTest extends TestCase
{
    public function test_consumer_max_poll_interval_defaults_high_enough_for_embedding_batches(): void
    {
        $interval = (int) config('kafka.consumer.max_poll_interval_ms');

        $this->assertGreaterThanOrEqual(900_000, $interval);
    }
}
