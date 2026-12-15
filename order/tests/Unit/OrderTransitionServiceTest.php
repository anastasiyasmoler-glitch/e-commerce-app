<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\OrderTransitionService;
use Mockery;
use Tests\TestCase;

class OrderTransitionServiceTest extends TestCase
{
    public function test_transition_to_delegates_to_repository(): void
    {
        $orders = Mockery::mock(OrderRepositoryInterface::class);
        $orders->shouldReceive('transitionStatus')
            ->once()
            ->with(9, OrderStatus::PaymentPending->value, OrderStatus::Paid->value)
            ->andReturnTrue();

        $service = new OrderTransitionService($orders);

        $this->assertTrue($service->transitionTo(
            9,
            OrderStatus::PaymentPending->value,
            OrderStatus::Paid->value,
        ));
    }

    public function test_transition_to_from_any_delegates_to_repository(): void
    {
        $from = [OrderStatus::PaymentPending->value, OrderStatus::PaymentFailed->value];
        $orders = Mockery::mock(OrderRepositoryInterface::class);
        $orders->shouldReceive('transitionStatusFromAny')
            ->once()
            ->with(4, $from, OrderStatus::Paid->value)
            ->andReturnFalse();

        $service = new OrderTransitionService($orders);

        $this->assertFalse($service->transitionToFromAny(4, $from, OrderStatus::Paid->value));
    }
}
