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

    public function test_allows_retry_payment_after_failure_status(): void
    {
        $this->assertTrue(OrderTransitionPolicy::canTransition(
            OrderStatus::PaymentFailed->value,
            OrderStatus::Paid->value,
        ));
        $this->assertTrue(OrderTransitionPolicy::canTransitionFromAny(
            [OrderStatus::PaymentPending->value, OrderStatus::PaymentFailed->value],
            OrderStatus::Paid->value,
        ));
    }

    public function test_transition_table_lists_stock_reserved_to_payment_pending(): void
    {
        $table = OrderTransitionPolicy::transitionTable();

        $this->assertContains(
            OrderStatus::PaymentPending->value,
            $table[OrderStatus::StockReserved->value],
        );
        $this->assertSame(
            $table[OrderStatus::StockReserved->value],
            OrderTransitionPolicy::allowedTargets(OrderStatus::StockReserved->value),
        );
    }
}
