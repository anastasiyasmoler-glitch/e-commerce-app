<?php

namespace Tests\Unit;

use App\Services\OrderKafkaIngestService;
use App\Services\OrderStockReservationHandler;
use App\Services\ProductSnapshotSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class OrderKafkaIngestServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_delegates_stock_topics_to_reservation_handler(): void
    {
        $snapshots = Mockery::mock(ProductSnapshotSyncService::class);
        $snapshots->shouldReceive('handle')->once()->with('stock.reserved', ['order_id' => 3]);

        $stock = Mockery::mock(OrderStockReservationHandler::class);
        $stock->shouldReceive('handle')->once()->with('stock.reserved', ['order_id' => 3]);

        $service = new OrderKafkaIngestService($snapshots, $stock);

        $service->handle('stock.reserved', ['order_id' => 3]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
