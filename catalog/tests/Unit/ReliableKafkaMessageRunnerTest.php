<?php

namespace Tests\Unit;

use Ecommerce\KafkaConsume\ReliableKafkaMessageRunner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ReliableKafkaMessageRunnerTest extends TestCase
{
    public function test_succeeds_without_retry(): void
    {
        $calls = 0;

        (new ReliableKafkaMessageRunner(maxAttempts: 3, baseBackoffMicroseconds: 0))
            ->run(function () use (&$calls): void {
                $calls++;
            });

        $this->assertSame(1, $calls);
    }

    public function test_retries_transient_failure_then_succeeds(): void
    {
        $calls = 0;

        (new ReliableKafkaMessageRunner(maxAttempts: 3, baseBackoffMicroseconds: 0))
            ->run(function () use (&$calls): void {
                $calls++;
                if ($calls < 2) {
                    throw new RuntimeException('transient');
                }
            });

        $this->assertSame(2, $calls);
    }

    public function test_throws_after_max_attempts(): void
    {
        $calls = 0;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('permanent');

        (new ReliableKafkaMessageRunner(maxAttempts: 3, baseBackoffMicroseconds: 0))
            ->run(function () use (&$calls): void {
                $calls++;
                throw new RuntimeException('permanent');
            });
    }
}
