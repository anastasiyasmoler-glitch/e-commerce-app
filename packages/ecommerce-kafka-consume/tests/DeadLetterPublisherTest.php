<?php

namespace Ecommerce\KafkaConsume\Tests;

use Ecommerce\KafkaConsume\DeadLetterPublisher;
use PHPUnit\Framework\TestCase;

class DeadLetterPublisherTest extends TestCase
{
    public function test_is_enabled_reads_kafka_config(): void
    {
        $enabled = new DeadLetterPublisher([
            'dlq' => ['enabled' => true, 'topic' => 'catalog.consumer.dlq'],
        ]);
        $this->assertTrue($enabled->isEnabled());

        $disabled = new DeadLetterPublisher([
            'dlq' => ['enabled' => false, 'topic' => 'catalog.consumer.dlq'],
        ]);
        $this->assertFalse($disabled->isEnabled());
    }
}
