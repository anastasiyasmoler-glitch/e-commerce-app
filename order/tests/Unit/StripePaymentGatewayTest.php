<?php

namespace Tests\Unit;

use App\Infrastructure\Payments\StripePaymentGateway;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StripePaymentGatewayTest extends TestCase
{
    public function test_parse_webhook_rejects_invalid_signature(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test_gateway_secret']);

        $gateway = new StripePaymentGateway;

        try {
            $gateway->parseWebhook('{}', ['Stripe-Signature' => 't=0,v1=invalid']);
            $this->fail('Expected signature verification to abort.');
        } catch (HttpException $exception) {
            $this->assertSame(400, $exception->getStatusCode());
        }
    }
}
