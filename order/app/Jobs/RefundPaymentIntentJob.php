<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class RefundPaymentIntentJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120, 300];

    public function __construct(
        public string $providerPaymentId,
        public string $idempotencyKey,
    ) {}

    public function handle(PaymentGatewayInterface $gateway): void
    {
        $gateway->refundPaymentIntent($this->providerPaymentId, $this->idempotencyKey);

        Payment::query()
            ->where('provider_payment_id', $this->providerPaymentId)
            ->update([
                'status' => PaymentStatus::Refunded->value,
                'error_message' => null,
            ]);
    }
}
