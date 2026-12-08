<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OrderKafkaIngestService;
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

class ConsumeOrdersCommand extends Command
{
    use AppliesKafkaConsumerFetchSize;
    use AppliesKafkaConsumerIdentity;
    use AppliesKafkaConsumerSession;
    use DecodesKafkaMessagePayload;
    use HandlesPoisonKafkaMessages;
    use ManualCommitKafkaConsume;

    protected $signature = 'kafka:consume-orders';

    protected $description = 'Consume catalog product events and stock saga replies for Order';

    public function handle(OrderKafkaIngestService $ingest, DeadLetterPublisher $dlq): int
    {
        $config = new ConsumerConfig;
        $config->setBroker((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setGroupId((string) config('kafka.consumer_group'));
        $this->applyKafkaConsumerInstanceId($config);
        $this->applyKafkaConsumerSession($config);
        $this->applyKafkaConsumerFetchSize($config);
        $config->setClientId('order-service');
        $config->setTopic(config('kafka.consume_topics'));
        $config->setInterval(0.5);

        $this->info('Listening: '.implode(', ', config('kafka.consume_topics')));

        $this->startKafkaConsumer($config, function (ConsumeMessage $message) use ($ingest, $dlq): bool {
            return $this->process($ingest, $message, $dlq);
        });

        return self::SUCCESS;
    }

    private function process(OrderKafkaIngestService $ingest, ConsumeMessage $message, DeadLetterPublisher $dlq): bool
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
