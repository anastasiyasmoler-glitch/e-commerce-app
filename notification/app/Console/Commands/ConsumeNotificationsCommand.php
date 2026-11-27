<?php

namespace App\Console\Commands;

use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerFetchSize;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerIdentity;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerSession;
use Ecommerce\KafkaConsume\Concerns\HandlesPoisonKafkaMessages;
use Ecommerce\KafkaConsume\Concerns\ManualCommitKafkaConsume;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use App\Services\NotificationDispatchService;
use Illuminate\Console\Command;
use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\ConsumerConfig;
use Throwable;

class ConsumeNotificationsCommand extends Command
{
    use AppliesKafkaConsumerFetchSize;
    use AppliesKafkaConsumerIdentity;
    use AppliesKafkaConsumerSession;
    use HandlesPoisonKafkaMessages;
    use ManualCommitKafkaConsume;

    protected $signature = 'kafka:consume-notifications';

    protected $description = 'Consume Kafka notification events and send email';

    public function handle(NotificationDispatchService $dispatcher, DeadLetterPublisher $dlq): int
    {
        $config = new ConsumerConfig;
        $config->setBroker((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setGroupId((string) config('kafka.consumer_group'));
        $this->applyKafkaConsumerInstanceId($config);
        $this->applyKafkaConsumerSession($config);
        $this->applyKafkaConsumerFetchSize($config);
        $config->setClientId('notification-service');
        $config->setTopic(config('kafka.topics'));
        $config->setInterval(0.5);

        $this->info('Listening on Kafka topics: '.implode(', ', config('kafka.topics')));

        $this->startKafkaConsumer($config, function (ConsumeMessage $message) use ($dispatcher, $dlq): bool {
            return $this->process($dispatcher, $message, $dlq);
        });

        return self::SUCCESS;
    }

    private function process(NotificationDispatchService $dispatcher, ConsumeMessage $message, DeadLetterPublisher $dlq): bool
    {
        try {
            $payload = json_decode((string) $message->getValue(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error('Skip invalid JSON: '.$exception->getMessage());

            return true;
        }

        if (! is_array($payload)) {
            $this->error('Skip non-object Kafka payload.');

            return true;
        }

        $recipient = (string) ($payload['email'] ?? $payload['recipient'] ?? '');

        if ($recipient === '') {
            $this->warn('Skip message without email on '.$message->getTopic());

            return true;
        }

        $this->runKafkaHandlerWithRetries(
            $message,
            fn () => $dispatcher->enqueue($message->getTopic(), $recipient, $payload),
            $dlq,
        );
        $this->info('Handled '.$message->getTopic().' for '.$recipient);

        return true;
    }
}