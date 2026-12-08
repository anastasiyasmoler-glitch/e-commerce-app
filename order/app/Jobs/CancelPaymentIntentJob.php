<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\PaymentGatewayInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class CancelPaymentIntentJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120, 300];

    public function __construct(public string $providerPaymentId) {}

    public function handle(PaymentGatewayInterface $gateway): void
    {
        $gateway->cancelPaymentIntent($this->providerPaymentId);
    }
}
