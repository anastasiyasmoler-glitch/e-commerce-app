<?php

namespace Tests\Unit;

use App\Infrastructure\ClickHouseClientFactory;
use App\Services\AnalyticsEventIngestService;
use ClickHouseDB\Client;
use ClickHouseDB\Statement;
use Mockery;
use Tests\TestCase;

class AnalyticsEventIngestServiceTest extends TestCase
{
    public function test_handle_stamps_missing_event_id_and_occurred_at_in_payload(): void
    {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('select')
            ->once()
            ->andReturn($this->clickHouseStatement(['total' => 0]));
        $client->shouldReceive('insert')
            ->once()
            ->withArgs(function (string $table, array $rows, array $columns): bool {
                if ($table !== 'events_raw' || $columns !== ['event_id', 'topic', 'payload', 'occurred_at']) {
                    return false;
                }

                $decoded = json_decode((string) $rows[0][2], true);

                return is_string($rows[0][0])
                    && $rows[0][0] !== ''
                    && is_array($decoded)
                    && ($decoded['event_id'] ?? null) === $rows[0][0]
                    && isset($decoded['occurred_at'])
                    && isset($decoded['schema_version']);
            });

        $factory = Mockery::mock(ClickHouseClientFactory::class);
        $factory->shouldReceive('make')->andReturn($client);

        $service = new AnalyticsEventIngestService($factory);
        $service->handle('order.created', ['order_id' => 7]);
    }

    public function test_handle_uses_occurred_at_from_payload(): void
    {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('select')
            ->once()
            ->andReturn($this->clickHouseStatement(['total' => 0]));
        $client->shouldReceive('insert')
            ->once()
            ->withArgs(function (string $table, array $rows, array $columns): bool {
                if ($table !== 'events_raw' || $columns !== ['event_id', 'topic', 'payload', 'occurred_at']) {
                    return false;
                }

                $payloadJson = (string) $rows[0][2];
                $decoded = json_decode($payloadJson, true);

                return $rows[0][1] === 'user.registered'
                    && is_array($decoded)
                    && ! isset($decoded['email'])
                    && ! isset($decoded['name'])
                    && isset($decoded['email_hash'])
                    && isset($decoded['name_hash'])
                    && str_starts_with((string) $rows[0][3], '2026-10-15');
            });

        $factory = Mockery::mock(ClickHouseClientFactory::class);
        $factory->shouldReceive('make')->andReturn($client);

        $service = new AnalyticsEventIngestService($factory);
        $service->handle('user.registered', [
            'user_id' => 1,
            'name' => 'Ada Lovelace',
            'email' => 'a@example.com',
            'occurred_at' => '2026-10-15T14:30:00+00:00',
        ]);
    }

    public function test_handle_hashes_email_on_order_events(): void
    {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('select')
            ->once()
            ->andReturn($this->clickHouseStatement(['total' => 0]));
        $client->shouldReceive('insert')
            ->once()
            ->withArgs(function (string $table, array $rows): bool {
                $decoded = json_decode((string) $rows[0][2], true);

                return $rows[0][1] === 'order.paid'
                    && is_array($decoded)
                    && ! isset($decoded['email'])
                    && isset($decoded['email_hash']);
            });

        $factory = Mockery::mock(ClickHouseClientFactory::class);
        $factory->shouldReceive('make')->andReturn($client);

        $service = new AnalyticsEventIngestService($factory);
        $service->handle('order.paid', [
            'order_id' => 1,
            'email' => 'buyer@example.com',
        ]);
    }

    public function test_handle_skips_duplicate_event_id(): void
    {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('select')
            ->once()
            ->andReturn($this->clickHouseStatement(['total' => 1]));
        $client->shouldNotReceive('insert');

        $factory = Mockery::mock(ClickHouseClientFactory::class);
        $factory->shouldReceive('make')->once()->andReturn($client);

        $service = new AnalyticsEventIngestService($factory);
        $service->handle('order.paid', [
            'event_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'order_id' => 9,
        ]);
    }

    public function test_handle_many_inserts_multiple_rows_in_one_clickhouse_call(): void
    {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('select')
            ->twice()
            ->andReturn($this->clickHouseStatement(['total' => 0], 2));
        $client->shouldReceive('insert')
            ->once()
            ->withArgs(function (string $table, array $rows, array $columns): bool {
                return $table === 'events_raw'
                    && count($rows) === 2
                    && $columns === ['event_id', 'topic', 'payload', 'occurred_at'];
            });

        $factory = Mockery::mock(ClickHouseClientFactory::class);
        $factory->shouldReceive('make')->andReturn($client);

        $service = new AnalyticsEventIngestService($factory);
        $service->handleMany([
            ['topic' => 'order.created', 'payload' => ['order_id' => 1]],
            ['topic' => 'order.paid', 'payload' => ['order_id' => 1]],
        ]);
    }

    public function test_handle_rejects_non_json_serializable_payload(): void
    {
        $factory = Mockery::mock(ClickHouseClientFactory::class);
        $factory->shouldNotReceive('make');

        $service = new AnalyticsEventIngestService($factory);

        $this->expectException(\InvalidArgumentException::class);
        $service->handle('user.registered', [
            'broken' => fopen('php://memory', 'r'),
        ]);
    }

    /**
     * @param  array<string, int|string>  $row
     */
    private function clickHouseStatement(array $row, int $fetchTimes = 1): Statement
    {
        $statement = Mockery::mock(Statement::class);
        $statement->shouldReceive('fetchOne')->times($fetchTimes)->andReturn($row);

        return $statement;
    }
}
