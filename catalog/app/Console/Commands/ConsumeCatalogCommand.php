<?php

namespace App\Console\Commands;

use App\Services\StockReservationService;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerFetchSize;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerIdentity;
use Ecommerce\KafkaConsume\Concerns\AppliesKafkaConsumerSession;
use Ecommerce\KafkaConsume\Concerns\HandlesPoisonKafkaMessages;
use Ecommerce\KafkaConsume\Concerns\ManualCommitKafkaConsume;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Console\Command;
use JsonException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\ConsumerConfig;
use Throwable;

class ConsumeCatalogCommand extends Command
{
    use AppliesKafkaConsumerFetchSize;
    use AppliesKafkaConsumerIdentity;
    use AppliesKafkaConsumerSession;
    use HandlesPoisonKafkaMessages;
    use ManualCommitKafkaConsume;

    protected $signature = 'kafka:consume-catalog';

    protected $description = 'Consume order.created and stock.release_requested from Kafka';

    public function handle(StockReservationService $stock, DeadLetterPublisher $dlq): int
    {
        $config = new ConsumerConfig;
        $config->setBroker((string) config('kafka.brokers'));
        $config->setUpdateBrokers(true);
        $config->setGroupId((string) config('kafka.consumer_group'));
        $this->applyKafkaConsumerInstanceId($config);
        $this->applyKafkaConsumerSession($config);
        $this->applyKafkaConsumerFetchSize($config);
        $config->setClientId('catalog-service');
        $config->setTopic(config('kafka.consume_topics'));
        $config->setInterval(0.5);

        $this->info('Listening: '.implode(', ', config('kafka.consume_topics')));

        $this->startKafkaConsumer($config, function (ConsumeMessage $message) use ($stock, $dlq): bool {
            return $this->process($stock, $message, $dlq);
        });

        return self::SUCCESS;
    }

    private function process(StockReservationService $stock, ConsumeMessage $message, DeadLetterPublisher $dlq): bool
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
            fn () => $stock->handle($message->getTopic(), $payload),
            $dlq,
        );
        $this->info('Handled '.$message->getTopic());

        return true;
    }
}