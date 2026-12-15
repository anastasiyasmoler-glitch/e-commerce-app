<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CatalogIndexIngestService;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerIdentity;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerSession;
use Ecommerce\KafkaConsume\Concerns\DecodesKafkaMessagePayload;
use Ecommerce\KafkaConsume\Concerns\HandlesPoisonKafkaMessages;
use Ecommerce\KafkaConsume\Concerns\ManualCommitKafkaConsume;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Console\Command;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\ConsumerConfig;

class ConsumeCatalogIndexCommand extends Command
{
    use AppliesKafkaConsumerIdentity;
    use AppliesKafkaConsumerSession;
    use DecodesKafkaMessagePayload;
    use HandlesPoisonKafkaMessages;
    use ManualCommitKafkaConsume;

    protected $signature = 'kafka:consume-catalog-index';

    protected $description = 'Consume Catalog product facts for the local search index (stub ingest)';

    public function handle(CatalogIndexIngestService $ingest, DeadLetterPublisher $dlq): int
    {
        $config = new ConsumerConfig;
        $config->setBroker((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setGroupId((string) config('kafka.consumer_group'));
        $this->applyKafkaConsumerInstanceId($config);
        $this->applyKafkaConsumerSession($config);
        $config->setClientId('recommendation-service');
        $config->setTopic(config('kafka.consume_topics'));
        $config->setInterval(0.5);

        $topics = config('kafka.consume_topics');
        $this->info('Listening: '.implode(', ', $topics));

        $this->startKafkaConsumer($config, function (ConsumeMessage $message) use ($ingest, $dlq): bool {
            return $this->process($ingest, $message, $dlq);
        });

        return self::SUCCESS;
    }

    private function process(CatalogIndexIngestService $ingest, ConsumeMessage $message, DeadLetterPublisher $dlq): bool
    {
        $payload = $this->decodeKafkaObjectPayload($message, $dlq);
        if ($payload === null) {
            return $this->shouldCommitAfterDecodeFailure($dlq);
        }

        $handled = $this->runKafkaHandlerWithRetries(
            $message,
            fn () => $ingest->handle($message->getTopic(), $payload),
            $dlq,
        );

        if ($handled) {
            $this->info('Handled '.$message->getTopic());
        }

        return $handled;
    }
}
