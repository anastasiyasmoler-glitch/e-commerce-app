<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\OrderPaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreatePaymentIntentJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 15, 30, 60, 120];

    public function __construct(public int $orderId) {}

    public function handle(OrderPaymentService $payments): void
    {
        $payments->createPaymentIntentForOrder($this->orderId);
    }
}
