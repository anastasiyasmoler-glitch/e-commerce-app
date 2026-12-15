<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\KafkaPublisherInterface;
use App\Http\Responses\GatewayLogoutResponse;
use App\Kafka\ArrayKafkaPublisher;
use App\Kafka\LonglangKafkaPublisher;
use App\Kafka\OutboxKafkaPublisher;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\Stock;
use App\Observers\AttributeObserver;
use App\Observers\CategoryObserver;
use App\Observers\ProductAttributeValueObserver;
use App\Observers\ProductObserver;
use App\Observers\StockObserver;
use App\Repositories\Contracts\CatalogReadRepositoryInterface;
use App\Repositories\Contracts\OutboxMessageRepositoryInterface;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Repositories\EloquentCatalogReadRepository;
use App\Repositories\EloquentOutboxMessageRepository;
use App\Repositories\EloquentStockRepository;
use App\Support\DeferredProductEventPublisher;
use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            CatalogReadRepositoryInterface::class,
            EloquentCatalogReadRepository::class,
        );
        $this->app->bind(
            StockRepositoryInterface::class,
            EloquentStockRepository::class,
        );
        $this->app->bind(
            OutboxMessageRepositoryInterface::class,
            EloquentOutboxMessageRepository::class,
        );
        $this->app->singleton(ArrayKafkaPublisher::class);
        $this->app->singleton(DeferredProductEventPublisher::class);
        $this->app->singleton(LonglangKafkaPublisher::class);
        $this->app->singleton(DeadLetterPublisher::class, fn () => new DeadLetterPublisher(config('kafka')));
        $this->app->bind(KafkaPublisherInterface::class, function ($app) {
            if ($app->environment('testing')) {
                return $app->make(ArrayKafkaPublisher::class);
            }

            return $app->make(OutboxKafkaPublisher::class);
        });

        $this->app->bind(LogoutResponseContract::class, GatewayLogoutResponse::class);
    }

    public function boot(): void
    {
        RateLimiter::for('catalog-api', function (Request $request): Limit {
            $perMinute = (int) config('catalog.rate_limit_per_minute', 120);

            return Limit::perMinute($perMinute)->by($request->ip() ?? 'unknown');
        });

        if (ProductionConfigGuard::shouldEnforceSecrets($this->app)) {
            ProductionConfigGuard::requireExplicitTrustedProxies(
                $this->app,
                config('trusted_proxies.at'),
            );
            ProductionConfigGuard::requireDebugDisabled($this->app);

            if ((string) config('gateway.trust_secret') === '') {
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be set in production for Filament admin trust.');
            }
        }

        Attribute::observe(AttributeObserver::class);
        Product::observe(ProductObserver::class);
        ProductAttributeValue::observe(ProductAttributeValueObserver::class);
        Category::observe(CategoryObserver::class);
        Stock::observe(StockObserver::class);
    }
}
