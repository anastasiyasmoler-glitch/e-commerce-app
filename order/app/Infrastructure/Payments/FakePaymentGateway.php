<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Dto\PaymentCheckoutResult;
use App\Dto\PaymentWebhookNotification;
use App\Enums\PaymentWebhookOutcome;

class FakePaymentGateway implements PaymentGatewayInterface
{
    public string $lastRefundProviderPaymentId = '';

    public int $refundCallCount = 0;

    public int $cancelCallCount = 0;

    public string $lastCancelProviderPaymentId = '';

    public bool $throwOnStart = false;

    public ?string $lastStartPaymentIdempotencyKey = null;

    public function providerName(): string
    {
        return 'stripe';
    }

    /**
     * @param  array<string, string>  $metadata
     */
    public function startPayment(
        int $amountCents,
        string $currency,
        array $metadata,
        ?string $idempotencyKey = null,
    ): PaymentCheckoutResult {
        if ($this->throwOnStart) {
            throw new \RuntimeException('payment_provider_unavailable');
        }

        $this->lastStartPaymentIdempotencyKey = $idempotencyKey;

        $orderId = $metadata['order_id'] ?? '0';

        return new PaymentCheckoutResult(
            provider: $this->providerName(),
            providerPaymentId: 'pi_fake_'.$orderId,
            amountCents: $amountCents,
            currency: $currency,
        );
    }

    public function clientSecretForPayment(string $providerPaymentId): string
    {
        return 'cs_fake_'.$providerPaymentId;
    }

    public function providerPaymentNotification(string $providerPaymentId): ?PaymentWebhookNotification
    {
        return null;
    }

    public function refundPaymentIntent(string $providerPaymentId, ?string $idempotencyKey = null): void
    {
        $this->refundCallCount++;
        $this->lastRefundProviderPaymentId = $providerPaymentId;
    }

    public function cancelPaymentIntent(string $providerPaymentId): void
    {
        $this->cancelCallCount++;
        $this->lastCancelProviderPaymentId = $providerPaymentId;
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function parseWebhook(string $payload, array $headers): ?PaymentWebhookNotification
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return null;
        }

        $outcome = PaymentWebhookOutcome::tryFrom((string) ($decoded['outcome'] ?? ''));
        $providerPaymentId = (string) ($decoded['provider_payment_id'] ?? '');

        if ($outcome === null || $providerPaymentId === '') {
            return null;
        }

        $amount = isset($decoded['amount_cents']) && is_numeric($decoded['amount_cents'])
            ? (int) $decoded['amount_cents']
            : null;
        $currency = isset($decoded['currency']) ? strtoupper((string) $decoded['currency']) : null;
        $metadataOrderId = isset($decoded['metadata_order_id']) && is_numeric($decoded['metadata_order_id'])
            ? (int) $decoded['metadata_order_id']
            : null;

        return new PaymentWebhookNotification(
            provider: $this->providerName(),
            providerPaymentId: $providerPaymentId,
            outcome: $outcome,
            failureReason: isset($decoded['failure_reason']) ? (string) $decoded['failure_reason'] : null,
            amountCents: $amount,
            currency: $currency,
            metadataOrderId: $metadataOrderId,
        );
    }
}
