<?php

namespace Tests\Unit;

use App\Policies\OrderPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderPolicyTest extends TestCase
{
    #[Test]
    public function analyst_cannot_fulfill_cancel_as_staff_or_checkout_others_payment(): void
    {
        $roles = ['analyst'];

        $this->assertFalse(OrderPolicy::staffCanFulfill($roles));
        $this->assertFalse(OrderPolicy::staffCanCancelAsStaff($roles));
        $this->assertFalse(OrderPolicy::canAccessPaymentCheckout($roles, 2, 99));
    }

    #[Test]
    public function admin_may_fulfill_cancel_as_staff_and_checkout_any_payment(): void
    {
        $roles = ['admin'];

        $this->assertTrue(OrderPolicy::staffCanFulfill($roles));
        $this->assertTrue(OrderPolicy::staffCanCancelAsStaff($roles));
        $this->assertTrue(OrderPolicy::canAccessPaymentCheckout($roles, 1, 99));
    }

    #[Test]
    public function customer_may_cancel_but_not_fulfill(): void
    {
        $roles = ['customer'];

        $this->assertTrue(OrderPolicy::customerMayCancel($roles));
        $this->assertFalse(OrderPolicy::staffCanFulfill($roles));
        $this->assertTrue(OrderPolicy::canAccessPaymentCheckout($roles, 5, 5));
    }
}
