<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;

class ExpireStaleOrdersService
{
    public function __construct(
        private readonly CancelOrderService $cancel,
    ) {}

    public function run(): int
    {
        $expired = 0;
        $thresholds = config('order.saga.stale_minutes');

        if (! is_array($thresholds)) {
            return 0;
        }

        foreach ($thresholds as $status => $minutes) {
            if (! is_string($status) || ! is_numeric($minutes) || (int) $minutes < 1) {
                continue;
            }

            $cutoff = now()->subMinutes((int) $minutes);

            Order::query()
                ->where('status', $status)
                ->where('updated_at', '<', $cutoff)
                ->orderBy('id')
                ->eachById(function (Order $order) use (&$expired): void {
                    try {
                        $this->cancel->cancelForViewer(
                            (int) $order->user_id,
                            false,
                            (int) $order->id,
                            'saga_timeout',
                        );
                        $expired++;
                    } catch (\Throwable) {
                        // Race with payment or manual cancel — skip.
                    }
                });
        }

        return $expired;
    }
}
