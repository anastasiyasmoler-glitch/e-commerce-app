<?php

namespace Ecommerce\KafkaConsume;

use Throwable;

/**
 * In-process retries before surfacing failure to the consumer loop (no offset commit).
 */
final class ReliableKafkaMessageRunner
{
    public function __construct(
        private readonly int $maxAttempts = 3,
        private readonly int $baseBackoffMicroseconds = 100_000,
    ) {}

    /**
     * @throws Throwable when all attempts fail
     */
    public function run(callable $handler): void
    {
        $attempt = 0;

        while (true) {
            try {
                $handler();

                return;
            } catch (Throwable $exception) {
                $attempt++;

                if ($attempt >= $this->maxAttempts) {
                    throw $exception;
                }

                usleep($this->baseBackoffMicroseconds * (2 ** ($attempt - 1)));
            }
        }
    }
}
