<?php

namespace Tests\Contract;

use App\Console\Commands\ConsumeCatalogIndexCommand;
use App\Services\CatalogIndexIngestService;
use Illuminate\Console\OutputStyle;
use longlang\phpkafka\Consumer\ConsumeMessage;
use longlang\phpkafka\Consumer\Consumer;
use Mockery;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\RecordingDeadLetterPublisher;
use Tests\TestCase;

class ConsumeCatalogIndexFailureContractTest extends TestCase
{
    /**
     * @var array<string, string> fixture filename => Kafka topic
     */
    private const FIXTURE_TOPICS = [
        'product.created.json' => 'product.created',
        'product.updated.json' => 'product.updated',
        'product.deleted.json' => 'product.deleted',
        'product.published.full.json' => 'product.published',
        'product.published.minimal.json' => 'product.published',
        'product.unpublished.json' => 'product.unpublished',
        'stock.changed.json' => 'stock.changed',
    ];

    public function test_consumer_process_accepts_each_catalog_fixture(): void
    {
        foreach (self::FIXTURE_TOPICS as $fixture => $topic) {
            $path = base_path('tests/Fixtures/CatalogKafka/'.$fixture);
            $raw = file_get_contents($path);
            $this->assertNotFalse($raw, 'Missing fixture '.$fixture);

            $message = $this->consumeMessage($topic, $raw);

            $ingest = Mockery::mock(CatalogIndexIngestService::class);
            $ingest->shouldReceive('handle')->once()->with($topic, Mockery::type('array'));

            $result = $this->invokeProcess($this->command(), $ingest, $message, new RecordingDeadLetterPublisher(false));

            $this->assertTrue($result, 'process should commit valid fixture '.$fixture);
        }
    }

    public function test_malformed_json_from_fixture_path_commits_to_dlq_without_ingest(): void
    {
        $message = $this->consumeMessage('product.updated', '{"id":1,');
        $dlq = new RecordingDeadLetterPublisher;

        $ingest = Mockery::mock(CatalogIndexIngestService::class);
        $ingest->shouldNotReceive('handle');

        $result = $this->invokeProcess($this->command(), $ingest, $message, $dlq);

        $this->assertTrue($result);
        $this->assertSame(1, $dlq->publishCount);
    }

    private function command(): ConsumeCatalogIndexCommand
    {
        $command = new ConsumeCatalogIndexCommand;
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput));

        return $command;
    }

    private function invokeProcess(
        ConsumeCatalogIndexCommand $command,
        CatalogIndexIngestService $ingest,
        ConsumeMessage $message,
        RecordingDeadLetterPublisher $dlq,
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
