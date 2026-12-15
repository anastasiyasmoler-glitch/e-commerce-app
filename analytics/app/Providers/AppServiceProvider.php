<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Repositories\EventMetricsRepositoryInterface;
use App\Repositories\ClickHouseEventMetricsRepository;
use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            EventMetricsRepositoryInterface::class,
            ClickHouseEventMetricsRepository::class,
        );
        $this->app->singleton(DeadLetterPublisher::class, fn () => new DeadLetterPublisher(config('kafka')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (ProductionConfigGuard::shouldEnforceSecrets($this->app)) {
            ProductionConfigGuard::requireExplicitTrustedProxies(
                $this->app,
                config('trusted_proxies.at'),
            );
            ProductionConfigGuard::requireDebugDisabled($this->app);

            $secret = config('gateway.trust_secret');

            if (! is_string($secret) || trim($secret) === '') {
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be set in production for analytics API trust.');
            }
        }
    }
}
