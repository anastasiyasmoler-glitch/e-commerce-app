<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Gateway role checks for Order HTTP actions (no local User model).
 * Analyst may list/view all orders but cannot mutate fulfillment, cancel as staff, or check out payment.
 */
final class OrderPolicy
{
    /**
     * @param  list<string>  $roles
     */
    public static function staffCanFulfill(array $roles): bool
    {
        return in_array('admin', $roles, true);
    }

    /**
     * @param  list<string>  $roles
     */
    public static function staffCanCancelAsStaff(array $roles): bool
    {
        return in_array('admin', $roles, true);
    }

    /**
     * @param  list<string>  $roles
     */
    public static function canAccessPaymentCheckout(array $roles, int $viewerUserId, int $orderUserId): bool
    {
        if ((int) $orderUserId === $viewerUserId) {
            return true;
        }

        return in_array('admin', $roles, true);
    }

    /**
     * @param  list<string>  $roles
     */
    public static function customerMayCancel(array $roles): bool
    {
        return in_array('customer', $roles, true);
    }
}
