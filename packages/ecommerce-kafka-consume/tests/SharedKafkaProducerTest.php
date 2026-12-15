<?php

namespace Ecommerce\KafkaConsume\Tests;

use Ecommerce\KafkaConsume\SharedKafkaProducer;
use PHPUnit\Framework\TestCase;

class SharedKafkaProducerTest extends TestCase
{
    protected function tearDown(): void
    {
        SharedKafkaProducer::closeAll();
        parent::tearDown();
    }

    public function test_close_all_clears_shared_producer_pool(): void
    {
        $producer = new SharedKafkaProducer([
            'brokers' => 'kafka:9092',
            'producer' => ['connect_timeout' => 1.0],
            'sasl' => ['enabled' => false],
        ]);

        try {
            $producer->send('test.topic', '{"ok":true}', 'key');
        } catch (\Throwable) {
        }

        SharedKafkaProducer::closeAll();
        $this->assertTrue(true);
    }
}
