<?php

namespace Tests\Unit;

use App\Console\Commands\ConsumeCatalogIndexCommand;
use App\Services\CatalogIndexIngestService;
use Ecommerce\KafkaConsume\DeadLetterPublisher;
use Illuminate\Console\OutputStyle;
use InvalidArgumentException;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\Consumer;
use Mockery;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\RecordingDeadLetterPublisher;
use Tests\TestCase;

class ConsumeCatalogIndexCommandTest extends TestCase
{
    public function test_process_returns_false_when_decode_fails_and_dlq_disabled(): void
    {
        $message = $this->consumeMessage('product.updated', 'not-json');

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldNotReceive('handle');

        $command = $this->command();
        $result = $this->invokeProcess($command, $ingest, $message, $this->deadLetterPublisher(false));

        $this->assertFalse($result);
    }

    public function test_process_returns_true_after_successful_ingest(): void
    {
        $message = $this->consumeMessage(
            'product.updated',
            json_encode(['id' => 1, 'store_id' => 1, 'name' => 'Chair'], JSON_THROW_ON_ERROR),
        );

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldReceive('handle')->once()->with('product.updated', Mockery::type('array'));

        $command = $this->command();
        $result = $this->invokeProcess($command, $ingest, $message, $this->deadLetterPublisher(false));

        $this->assertTrue($result);
    }

    public function test_process_does_not_commit_when_ingest_fails_and_dlq_disabled(): void
    {
        config([
            'kafka.consumer_handler.max_attempts' => 1,
            'kafka.consumer_handler.backoff_base_ms' => 1,
        ]);

        $message = $this->consumeMessage(
            'product.updated',
            json_encode(['id' => 1, 'store_id' => 1, 'name' => 'Chair'], JSON_THROW_ON_ERROR),
        );

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldReceive('handle')->once()->andThrow(new RuntimeException('database unavailable'));

        $command = $this->command();

        $this->expectException(RuntimeException::class);
        $this->invokeProcess($command, $ingest, $message, $this->deadLetterPublisher(false));
    }

    public function test_process_commits_after_decode_failure_when_dlq_enabled(): void
    {
        $message = $this->consumeMessage('product.updated', 'not-json');
        $dlq = new RecordingDeadLetterPublisher;

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldNotReceive('handle');

        $result = $this->invokeProcess($this->command(), $ingest, $message, $dlq);

        $this->assertTrue($result);
        $this->assertSame(1, $dlq->publishCount);
        $this->assertSame($message, $dlq->lastMessage);
    }

    public function test_process_returns_false_when_payload_is_json_null_and_dlq_disabled(): void
    {
        $message = $this->consumeMessage('product.updated', 'null');

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldNotReceive('handle');

        $result = $this->invokeProcess(
            $this->command(),
            $ingest,
            $message,
            $this->deadLetterPublisher(false),
        );

        $this->assertFalse($result);
    }

    public function test_process_commits_after_non_object_json_when_dlq_enabled(): void
    {
        $message = $this->consumeMessage('product.updated', 'null');
        $dlq = new RecordingDeadLetterPublisher;

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldNotReceive('handle');

        $result = $this->invokeProcess($this->command(), $ingest, $message, $dlq);

        $this->assertTrue($result);
        $this->assertSame(1, $dlq->publishCount);
        $this->assertInstanceOf(InvalidArgumentException::class, $dlq->lastError);
    }

    public function test_process_commits_after_ingest_failure_when_dlq_enabled(): void
    {
        config([
            'kafka.consumer_handler.max_attempts' => 1,
            'kafka.consumer_handler.backoff_base_ms' => 1,
        ]);

        $message = $this->consumeMessage(
            'product.updated',
            json_encode(['id' => 1, 'store_id' => 1, 'name' => 'Chair'], JSON_THROW_ON_ERROR),
        );
        $dlq = new RecordingDeadLetterPublisher;

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldReceive('handle')->once()->andThrow(new RuntimeException('database unavailable'));

        $result = $this->invokeProcess($this->command(), $ingest, $message, $dlq);

        $this->assertTrue($result);
        $this->assertSame(1, $dlq->publishCount);
        $this->assertInstanceOf(RuntimeException::class, $dlq->lastError);
    }

    private function command(): ConsumeCatalogIndexCommand
    {
        $command = new ConsumeCatalogIndexCommand;
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput));

        return $command;
    }

    private function deadLetterPublisher(bool $enabled): DeadLetterPublisher
    {
        config([
            'kafka.dlq.enabled' => $enabled,
            'kafka.dlq.topic' => 'recommendation.consumer.dlq',
            'kafka.brokers' => 'kafka:9092',
        ]);

        return new DeadLetterPublisher(config('kafka'));
    }

    private function invokeProcess(
        ConsumeCatalogIndexCommand $command,
        CatalogIndexIngestService $ingest,
        ConsumeMessage $message,
        DeadLetterPublisher $dlq,
    ): bool {
        $method = new \ReflectionMethod($command, 'process');
        $method->setAccessible(true);

        return $method->invoke($command, $ingest, $message, $dlq);
    }

    private function consumeMessage(string $topic, ?string $value): ConsumeMessage
    {
        $consumer = Mockery::mock(Consumer::class);

        return new ConsumeMessage($consumer, $topic, 0, null, $value, []);
    }
}
