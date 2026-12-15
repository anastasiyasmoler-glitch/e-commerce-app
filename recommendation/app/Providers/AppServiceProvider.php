<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\LlmClient;
use App\Infrastructure\GeminiLlmClient;
use App\Infrastructure\QdrantProductVectorRepository;
use App\Repositories\Contracts\CatalogProductProjectionRepositoryInterface;
use App\Repositories\Contracts\ConversationRepositoryInterface;
use App\Repositories\Contracts\ProductVectorIndexInterface;
use App\Repositories\PgsqlCatalogProductProjectionRepository;
use App\Repositories\PgsqlConversationRepository;
use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            CatalogProductProjectionRepositoryInterface::class,
            PgsqlCatalogProductProjectionRepository::class,
        );
        $this->app->bind(ConversationRepositoryInterface::class, PgsqlConversationRepository::class);
        $this->app->bind(LlmClient::class, GeminiLlmClient::class);
        $this->app->singleton(ProductVectorIndexInterface::class, QdrantProductVectorRepository::class);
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
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be set in production for recommendation API trust.');
            }
        }

        RateLimiter::for('recommendation-chat', function (Request $request): Limit {
            $perMinute = (int) config('recommendation.chat.rate_limit_per_minute', 20);
            $userId = $request->attributes->get('auth_user_id');

            $key = is_numeric($userId)
                ? 'recommendation-chat:user:'.(int) $userId
                : 'recommendation-chat:ip:'.$request->ip();

            return Limit::perMinute(max(1, $perMinute))->by($key);
        });
    }
}
