<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Dto\PaymentCheckoutResult;
use App\Dto\PaymentWebhookNotification;

interface PaymentGatewayInterface
{
    public function providerName(): string;

    /**
     * @param  array<string, string>  $metadata
     */
    public function startPayment(
        int $amountCents,
        string $currency,
        array $metadata,
        ?string $idempotencyKey = null,
    ): PaymentCheckoutResult;

    public function clientSecretForPayment(string $providerPaymentId): string;

    public function refundPaymentIntent(string $providerPaymentId, ?string $idempotencyKey = null): void;

    public function cancelPaymentIntent(string $providerPaymentId): void;

    /**
     * @param  array<string, string>  $headers
     */
    public function parseWebhook(string $payload, array $headers): ?PaymentWebhookNotification;
}
