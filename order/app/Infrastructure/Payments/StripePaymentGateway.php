<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Dto\PaymentCheckoutResult;
use App\Dto\PaymentWebhookNotification;
use App\Enums\PaymentWebhookOutcome;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Stripe;
use Stripe\Webhook;

class StripePaymentGateway implements PaymentGatewayInterface
{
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
        Stripe::setApiKey((string) config('services.stripe.secret'));

        $options = [];
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $options['idempotency_key'] = $idempotencyKey;
        }

        $intent = PaymentIntent::create([
            'amount' => $amountCents,
            'currency' => strtolower($currency),
            'automatic_payment_methods' => ['enabled' => true],
            'metadata' => $metadata,
        ], $options);

        return new PaymentCheckoutResult(
            provider: $this->providerName(),
            providerPaymentId: (string) $intent->id,
            amountCents: $amountCents,
            currency: $currency,
        );
    }

    public function refundPaymentIntent(string $providerPaymentId, ?string $idempotencyKey = null): void
    {
        Stripe::setApiKey((string) config('services.stripe.secret'));

        $options = [];
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $options['idempotency_key'] = $idempotencyKey;
        }

        Refund::create([
            'payment_intent' => $providerPaymentId,
        ], $options);
    }

    public function cancelPaymentIntent(string $providerPaymentId): void
    {
        if ($providerPaymentId === '' || str_starts_with($providerPaymentId, 'creating:') || str_starts_with($providerPaymentId, 'pi_fake_')) {
            return;
        }

        Stripe::setApiKey((string) config('services.stripe.secret'));

        $intent = PaymentIntent::retrieve($providerPaymentId);

        if (in_array($intent->status, ['succeeded', 'canceled'], true)) {
            return;
        }

        $intent->cancel();
    }

    public function clientSecretForPayment(string $providerPaymentId): string
    {
        Stripe::setApiKey((string) config('services.stripe.secret'));

        $intent = PaymentIntent::retrieve($providerPaymentId);
        $secret = (string) ($intent->client_secret ?? '');

        if ($secret === '') {
            throw new \RuntimeException('Stripe PaymentIntent client secret is missing.');
        }

        return $secret;
    }

    public function providerPaymentNotification(string $providerPaymentId): ?PaymentWebhookNotification
    {
        if ($providerPaymentId === '' || str_starts_with($providerPaymentId, 'creating:')) {
            return null;
        }

        Stripe::setApiKey((string) config('services.stripe.secret'));

        $intent = PaymentIntent::retrieve($providerPaymentId);
        $status = (string) ($intent->status ?? '');
        $amountCents = isset($intent->amount) ? (int) $intent->amount : null;
        $currency = isset($intent->currency) ? strtoupper((string) $intent->currency) : null;
        $metadataOrderId = $intent->metadata['order_id'] ?? null;
        $orderIdFromMetadata = is_numeric($metadataOrderId) ? (int) $metadataOrderId : null;

        if ($status === 'succeeded') {
            return new PaymentWebhookNotification(
                provider: $this->providerName(),
                providerPaymentId: $providerPaymentId,
                outcome: PaymentWebhookOutcome::Succeeded,
                amountCents: $amountCents,
                currency: $currency,
                metadataOrderId: $orderIdFromMetadata,
            );
        }

        if ($status === 'canceled') {
            return new PaymentWebhookNotification(
                provider: $this->providerName(),
                providerPaymentId: $providerPaymentId,
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'payment_canceled',
                amountCents: $amountCents,
                currency: $currency,
                metadataOrderId: $orderIdFromMetadata,
            );
        }

        $lastError = $intent->last_payment_error ?? null;
        if ($status === 'requires_payment_method' && $lastError !== null) {
            $message = (string) ($lastError->message ?? 'payment_failed');

            return new PaymentWebhookNotification(
                provider: $this->providerName(),
                providerPaymentId: $providerPaymentId,
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: $message,
                amountCents: $amountCents,
                currency: $currency,
                metadataOrderId: $orderIdFromMetadata,
            );
        }

        return null;
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function parseWebhook(string $payload, array $headers): ?PaymentWebhookNotification
    {
        $signature = $headers['Stripe-Signature'] ?? '';

        $secret = (string) config('services.stripe.webhook_secret');

        try {
            $event = Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException) {
            abort(400, 'Invalid webhook signature.');
        }

        $array = $event->toArray();
        $type = (string) ($array['type'] ?? '');

        $intentId = (string) data_get($array, 'data.object.id', '');

        if ($intentId === '') {
            return null;
        }

        $amountCents = data_get($array, 'data.object.amount');
        $currency = data_get($array, 'data.object.currency');
        $amount = is_numeric($amountCents) ? (int) $amountCents : null;
        $currencyCode = is_string($currency) && $currency !== '' ? strtoupper($currency) : null;
        $metadataOrderId = data_get($array, 'data.object.metadata.order_id');
        $orderIdFromMetadata = is_numeric($metadataOrderId) ? (int) $metadataOrderId : null;

        if ($type === 'payment_intent.succeeded') {
            return new PaymentWebhookNotification(
                provider: $this->providerName(),
                providerPaymentId: $intentId,
                outcome: PaymentWebhookOutcome::Succeeded,
                amountCents: $amount,
                currency: $currencyCode,
                metadataOrderId: $orderIdFromMetadata,
            );
        }

        if ($type === 'payment_intent.payment_failed') {
            $message = (string) data_get($array, 'data.object.last_payment_error.message', 'payment_failed');

            return new PaymentWebhookNotification(
                provider: $this->providerName(),
                providerPaymentId: $intentId,
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: $message,
                amountCents: $amount,
                currency: $currencyCode,
                metadataOrderId: $orderIdFromMetadata,
            );
        }

        return null;
    }
}
