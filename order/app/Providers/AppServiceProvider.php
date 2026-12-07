<?php

namespace App\Providers;

use App\Contracts\KafkaPublisherInterface;
use App\Contracts\PaymentGatewayInterface;
use App\Infrastructure\Payments\FakePaymentGateway;
use App\Infrastructure\Payments\StripePaymentGateway;
use App\Kafka\ArrayKafkaPublisher;
use App\Kafka\LonglangKafkaPublisher;
use App\Kafka\OutboxKafkaPublisher;
use App\Repositories\Contracts\OrderIdempotencyRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\OutboxMessageRepositoryInterface;
use App\Repositories\Contracts\ProductSnapshotRepositoryInterface;
use App\Repositories\EloquentOrderIdempotencyRepository;
use App\Repositories\EloquentOrderRepository;
use App\Repositories\EloquentOutboxMessageRepository;
use App\Repositories\EloquentProductSnapshotRepository;
use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            OutboxMessageRepositoryInterface::class,
            EloquentOutboxMessageRepository::class,
        );

        $this->app->bind(OrderRepositoryInterface::class, EloquentOrderRepository::class);
        $this->app->bind(ProductSnapshotRepositoryInterface::class, EloquentProductSnapshotRepository::class);
        $this->app->bind(OrderIdempotencyRepositoryInterface::class, EloquentOrderIdempotencyRepository::class);

        $this->app->singleton(ArrayKafkaPublisher::class);
        $this->app->singleton(LonglangKafkaPublisher::class);
        $this->app->singleton(DeadLetterPublisher::class, fn () => new DeadLetterPublisher(config('kafka')));

        $this->app->bind(KafkaPublisherInterface::class, OutboxKafkaPublisher::class);

        $this->app->bind(
            PaymentGatewayInterface::class,
            $this->app->environment('testing') ? FakePaymentGateway::class : StripePaymentGateway::class,
        );
    }

    public function boot(): void
    {
        RateLimiter::for('order-create', function (Request $request): Limit {
            $userId = $request->attributes->get('auth_user_id');

            return Limit::perMinute((int) config('order.rate_limits.create_per_minute', 30))
                ->by(is_numeric($userId) ? 'user:'.(int) $userId : $request->ip());
        });

        if (ProductionConfigGuard::shouldEnforceSecrets($this->app)) {
            ProductionConfigGuard::requireExplicitTrustedProxies(
                $this->app,
                config('trusted_proxies.at'),
            );
            ProductionConfigGuard::requireDebugDisabled($this->app);

            $gatewaySecret = config('gateway.trust_secret');

            if (
                ! is_string($gatewaySecret)
                || trim($gatewaySecret) === ''
                || str_contains($gatewaySecret, 'local-gateway-trust-secret')
            ) {
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be a unique value in production for order API trust.');
            }

            $secret = config('services.stripe.webhook_secret');

            if (
                ! is_string($secret)
                || trim($secret) === ''
                || $secret === 'whsec_'
                || str_contains($secret, 'placeholder')
                || str_contains($secret, 'whsec_placeholder')
            ) {
                throw new \RuntimeException('STRIPE_WEBHOOK_SECRET must be set to a real webhook signing secret in production.');
            }
        }
    }
}
