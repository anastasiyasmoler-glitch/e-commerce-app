<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\View;
use Tests\TestCase;

class OrderEmailViewsTest extends TestCase
{
    public function test_cancelled_email_maps_insufficient_stock_to_human_copy(): void
    {
        $html = View::make('emails.order-cancelled', [
            'payload' => [
                'order_id' => 7,
                'reason' => 'insufficient_stock',
                'total_cents' => 1999,
                'currency' => 'USD',
            ],
        ])->render();

        $this->assertStringContainsString('The item is no longer available.', $html);
        $this->assertStringNotContainsString('insufficient_stock', $html);
    }

    public function test_cancelled_plain_email_includes_order_total(): void
    {
        $text = View::make('emails.text.order-cancelled', [
            'payload' => [
                'order_id' => 7,
                'reason' => 'insufficient_stock',
                'total_cents' => 1999,
                'currency' => 'USD',
            ],
        ])->render();

        $this->assertStringContainsString('The item is no longer available.', $text);
        $this->assertStringContainsString('19.99', $text);
    }
}
