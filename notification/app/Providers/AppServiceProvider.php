<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\LonglangKafkaPublisher;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use App\Repositories\MongoNotificationLogRepository;
use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use MongoDB\Laravel\Connection as MongoConnection;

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
            ProductionConfigGuard::requireDebugDisabled($this->app);

            $secret = config('gateway.trust_secret');

            if (! is_string($secret) || trim($secret) === '') {
                throw new \RuntimeException('GATEWAY_TRUST_SECRET must be set in production for notification API trust.');
            }
        }

        $this->ensureNotificationLogDedupeIndex();
    }

    private function ensureNotificationLogDedupeIndex(): void
    {
        try {
            $connection = DB::connection('mongodb');
            if (! $connection instanceof MongoConnection) {
                return;
            }

            $collection = $connection->getCollection('notification_logs');
            $collection->createIndex(
                ['dedupe_key' => 1],
                [
                    'unique' => true,
                    'name' => 'notification_logs_dedupe_key_unique_inflight',
                    'partialFilterExpression' => [
                        'dedupe_key' => ['$type' => 'string'],
                        'status' => ['$in' => ['pending', 'sent']],
                    ],
                ],
            );
            $collection->createIndex(
                ['created_at' => -1],
                ['name' => 'notification_logs_created_at_desc'],
            );
            $collection->createIndex(
                ['status' => 1, 'created_at' => -1],
                ['name' => 'notification_logs_status_created_at'],
            );
        } catch (\Throwable) {
            // Mongo may be unavailable during artisan package discovery in CI without a broker.
        }
    }
}
