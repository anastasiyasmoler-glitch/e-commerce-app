<?php

namespace App\Console\Commands;

use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerIdentity;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerFetchSize;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerSession;
use Ecommerce\KafkaConsume\Concerns\HandlesPoisonKafkaMessages;
use Ecommerce\KafkaConsume\Concerns\ManualCommitKafkaConsume;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use App\Services\AnalyticsEventIngestService;
use Illuminate\Console\Command;
use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\ConsumerConfig;
use Throwable;

class ConsumeAnalyticsEventsCommand extends Command
{
    use AppliesKafkaConsumerIdentity;
    use AppliesKafkaConsumerFetchSize;
    use AppliesKafkaConsumerSession;
    use HandlesPoisonKafkaMessages;
    use ManualCommitKafkaConsume;

    protected $signature = 'kafka:consume-analytics';

    protected $description = 'Consume Auth, Order, and Search facts into ClickHouse';

    public function handle(AnalyticsEventIngestService $ingest, DeadLetterPublisher $dlq): int
    {
        $config = new ConsumerConfig;
        $config->setBroker((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setGroupId((string) config('kafka.consumer_group'));
        $this->applyKafkaConsumerInstanceId($config);
        $this->applyKafkaConsumerSession($config);
        $this->applyKafkaConsumerFetchSize($config);
        $config->setClientId('analytics-service');
        $config->setTopic(config('kafka.consume_topics'));
        $config->setInterval(0.5);

        $topics = config('kafka.consume_topics');
        $this->info('Listening: '.implode(', ', $topics));

        $this->startKafkaConsumer($config, function (ConsumeMessage $message) use ($ingest, $dlq): bool {
            return $this->process($ingest, $message, $dlq);
        });

        return self::SUCCESS;
    }

    private function process(AnalyticsEventIngestService $ingest, ConsumeMessage $message, DeadLetterPublisher $dlq): bool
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

        $this->runKafkaHandlerWithRetries(
            $message,
            fn () => $ingest->handle($message->getTopic(), $payload),
            $dlq,
        );
        $this->info('Handled '.$message->getTopic());

        return true;
    }
}