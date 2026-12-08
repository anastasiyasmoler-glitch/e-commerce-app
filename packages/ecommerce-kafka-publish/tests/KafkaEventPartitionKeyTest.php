<?php

declare(strict_types=1);

namespace Ecommerce\KafkaPublish\Tests;

use Ecommerce\KafkaPublish\KafkaEventPartitionKey;
use PHPUnit\Framework\TestCase;

class KafkaEventPartitionKeyTest extends TestCase
{
    public function test_product_events_use_product_id_from_id_field(): void
    {
        $key = KafkaEventPartitionKey::for('product.updated', ['id' => 42, 'store_id' => 1]);

        $this->assertSame('42', $key);
    }

    public function test_category_events_use_category_id(): void
    {
        $key = KafkaEventPartitionKey::for('category.deleted', ['id' => 7, 'store_id' => 1]);

        $this->assertSame('7', $key);
    }

    public function test_stock_changed_uses_product_id(): void
    {
        $key = KafkaEventPartitionKey::for('stock.changed', ['product_id' => 99, 'store_id' => 1]);

        $this->assertSame('99', $key);
    }

    public function test_saga_events_use_order_id(): void
    {
        $key = KafkaEventPartitionKey::for('stock.reserved', ['order_id' => 1001]);

        $this->assertSame('1001', $key);
    }
}