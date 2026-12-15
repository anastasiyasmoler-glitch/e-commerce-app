<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\NotificationDispatchService;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerIdentity;
use Ecommerce\KafkaConsume\Concerns\ManualCommitKafkaConsume;
use Ecommerce\KafkaConsume\ReliableKafkaMessageRunner;
use Illuminate\Console\Command;
use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\ConsumerConfig;
use Throwable;

class ConsumeNotificationDlqCommand extends Command
{
    use AppliesKafkaConsumerIdentity;
    use ManualCommitKafkaConsume;

    protected $signature = 'kafka:consume-notifications-dlq';

    protected $description = 'Consume notifications.dlq and replay failed email deliveries once';

    public function handle(NotificationDispatchService $dispatcher): int
    {
        $topic = (string) config('kafka.dlq.topic');

        $config = new ConsumerConfig;
        $config->setBroker((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setGroupId((string) config('kafka.consumer_group').'-dlq');
        $this->applyKafkaConsumerInstanceId($config);
        $config->setClientId('notification-dlq');
        $config->setTopic([$topic]);
        $config->setInterval(0.5);

        $this->info('Listening on DLQ topic: '.$topic);

        $this->startKafkaConsumer($config, function (ConsumeMessage $message) use ($dispatcher): bool {
            return $this->process($dispatcher, $message);
        });

        return self::SUCCESS;
    }

    private function process(NotificationDispatchService $dispatcher, ConsumeMessage $message): bool
    {
        try {
            $body = json_decode((string) $message->getValue(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error('Skip invalid DLQ JSON: '.$exception->getMessage());

            return true;
        }

        if (! is_array($body)) {
            $this->error('Skip non-object DLQ payload.');

            return true;
        }

        try {
            (new ReliableKafkaMessageRunner)->run(
                fn () => $dispatcher->replayFromDlq($body),
            );
            $this->info('Replayed DLQ message for event '.($body['event'] ?? 'unknown'));

            return true;
        } catch (Throwable $exception) {
            $this->error('DLQ replay failed: '.$exception->getMessage());

            throw $exception;
        }
    }
}
