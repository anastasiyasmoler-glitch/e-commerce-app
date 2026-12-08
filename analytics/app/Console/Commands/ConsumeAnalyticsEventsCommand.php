<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AnalyticsEventIngestService;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerFetchSize;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerIdentity;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerSession;
use Ecommerce\KafkaConsume\Concerns\DecodesKafkaMessagePayload;
use Ecommerce\KafkaConsume\Concerns\HandlesPoisonKafkaMessages;
use Ecommerce\KafkaConsume\Concerns\ManualCommitKafkaConsume;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Console\Command;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\ConsumerConfig;

class ConsumeAnalyticsEventsCommand extends Command
{
    use AppliesKafkaConsumerFetchSize;
    use AppliesKafkaConsumerIdentity;
    use AppliesKafkaConsumerSession;
    use DecodesKafkaMessagePayload;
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
        $payload = $this->decodeKafkaObjectPayload($message, $dlq);
        if ($payload === null) {
            return $this->shouldCommitAfterDecodeFailure($dlq);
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
