<?php

namespace App\Providers;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\LonglangKafkaPublisher;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use App\Repositories\MongoNotificationLogRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationLogRepositoryInterface::class, MongoNotificationLogRepository::class);
        $this->app->singleton(LonglangKafkaPublisher::class);
        $this->app->bind(KafkaPublisherInterface::class, LonglangKafkaPublisher::class);
        $this->app->singleton(DeadLetterPublisher::class, fn () => new DeadLetterPublisher(config('kafka')));
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            $secret = config('gateway.trust_secret');

            if (! is_string($secret) || trim($secret) === '') {
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be set in production for notification API trust.');
            }
        }
    }
}
