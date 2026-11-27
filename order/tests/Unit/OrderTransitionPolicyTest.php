<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Support\OrderTransitionPolicy;
use PHPUnit\Framework\TestCase;

class OrderTransitionPolicyTest extends TestCase
{
    public function test_allows_happy_path_transitions(): void
    {
        $this->assertTrue(OrderTransitionPolicy::canTransition(
            OrderStatus::Created->value,
            OrderStatus::StockReserved->value,
        ));
        $this->assertTrue(OrderTransitionPolicy::canTransition(
            OrderStatus::PaymentPending->value,
            OrderStatus::Paid->value,
        ));
        $this->assertTrue(OrderTransitionPolicy::canTransition(
            OrderStatus::Confirmed->value,
            OrderStatus::Shipped->value,
        ));
    }

    public function test_denies_invalid_jump(): void
    {
        $this->assertFalse(OrderTransitionPolicy::canTransition(
            OrderStatus::Created->value,
            OrderStatus::Paid->value,
        ));
        $this->assertFalse(OrderTransitionPolicy::canTransition(
            OrderStatus::Completed->value,
            OrderStatus::Cancelled->value,
        ));
    }
}
