<?php

namespace App\Providers;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\LonglangKafkaPublisher;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use App\Repositories\MongoNotificationLogRepository;
use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationLogRepositoryInterface::class, MongoNotificationLogRepository::class);
        $this->app->singleton(LonglangKafkaPublisher::class);
        $this->app->bind(KafkaPublisherInterface::class, LonglangKafkaPublisher::class);
        $this->app->singleton(DeadLetterPublisher::class, function (): DeadLetterPublisher {
            $kafka = config('kafka');
            $poison = is_array($kafka['consumer_poison_dlq'] ?? null) ? $kafka['consumer_poison_dlq'] : [];

            $kafka['dlq'] = [
                'enabled' => filter_var($poison['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'topic' => (string) ($poison['topic'] ?? 'notifications.consumer.dlq'),
            ];

            return new DeadLetterPublisher($kafka);
        });
    }

    public function boot(): void
    {
        if (ProductionConfigGuard::shouldEnforceSecrets($this->app)) {
            ProductionConfigGuard::requireExplicitTrustedProxies(
                $this->app,
                config('trusted_proxies.at'),
            );

            $secret = config('gateway.trust_secret');

            if (! is_string($secret) || trim($secret) === '') {
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be set in production for notification API trust.');
            }
        }
    }
}
