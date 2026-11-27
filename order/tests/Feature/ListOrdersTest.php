<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_requires_customer_or_staff_role(): void
    {
        $this->getJson('/orders', $this->gatewayHeaders(1, 'vendor@example.com', 'vendor'))->assertForbidden();
    }

    public function test_customer_sees_only_own_orders(): void
    {
        Order::query()->create([
            'user_id' => 10,
            'user_email' => 'mine@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 100,
            'currency' => 'USD',
        ]);

        Order::query()->create([
            'user_id' => 99,
            'user_email' => 'other@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 200,
            'currency' => 'USD',
        ]);

        $response = $this->getJson('/orders', $this->gatewayHeaders(10, 'mine@example.com', 'customer'));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', 10);
    }

    public function test_analyst_sees_all_orders(): void
    {
        Order::query()->create([
            'user_id' => 1,
            'user_email' => 'a@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 100,
            'currency' => 'USD',
        ]);

        Order::query()->create([
            'user_id' => 2,
            'user_email' => 'b@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 200,
            'currency' => 'USD',
        ]);

        $this->getJson('/orders', $this->gatewayHeaders(5, 'analyst@example.com', 'analyst'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_customer_status_query_is_ignored(): void
    {
        Order::query()->create([
            'user_id' => 10,
            'user_email' => 'mine@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 100,
            'currency' => 'USD',
        ]);

        Order::query()->create([
            'user_id' => 10,
            'user_email' => 'mine@example.com',
            'status' => OrderStatus::Cancelled->value,
            'total_cents' => 200,
            'currency' => 'USD',
        ]);

        $this->getJson('/orders?'.http_build_query(['status' => OrderStatus::Created->value]), $this->gatewayHeaders(10, 'mine@example.com', 'customer'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_staff_can_filter_orders_by_status(): void
    {
        Order::query()->create([
            'user_id' => 1,
            'user_email' => 'a@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 100,
            'currency' => 'USD',
        ]);

        Order::query()->create([
            'user_id' => 2,
            'user_email' => 'b@example.com',
            'status' => OrderStatus::Cancelled->value,
            'total_cents' => 200,
            'currency' => 'USD',
        ]);

        $this->getJson('/orders?'.http_build_query(['status' => OrderStatus::Cancelled->value]), $this->gatewayHeaders(9, 'admin@example.com', 'admin'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', OrderStatus::Cancelled->value);
    }

    public function test_show_returns_not_found_for_another_users_order(): void
    {
        $order = Order::query()->create([
            'user_id' => 3,
            'user_email' => 'owner@example.com',
            'status' => OrderStatus::Created->value,
            'total_cents' => 100,
            'currency' => 'USD',
        ]);

        $this->getJson('/orders/'.$order->id, $this->gatewayHeaders(4, 'stranger@example.com', 'customer'))->assertNotFound();
    }

    public function test_analyst_cannot_fetch_payment_details_for_another_users_order(): void
    {
        $order = Order::query()->create([
            'user_id' => 8,
            'user_email' => 'owner2@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 500,
            'currency' => 'USD',
        ]);

        $this->getJson('/orders/'.$order->id.'/payment', $this->gatewayHeaders(5, 'analyst@example.com', 'analyst'))
            ->assertForbidden();
    }

    public function test_payment_details_returns_not_found_for_another_users_order(): void
    {
        $order = Order::query()->create([
            'user_id' => 8,
            'user_email' => 'owner2@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 500,
            'currency' => 'USD',
        ]);

        $this->getJson('/orders/'.$order->id.'/payment', $this->gatewayHeaders(9, 'stranger2@example.com', 'customer'))->assertNotFound();
    }
}
