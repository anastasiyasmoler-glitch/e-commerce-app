<?php

declare(strict_types=1);

namespace App\Services;

use App\Kafka\LonglangKafkaPublisher;
use App\Repositories\Contracts\OutboxMessageRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

class OutboxPublisherService
{
    public function __construct(
        private readonly OutboxMessageRepositoryInterface $outbox,
        private readonly LonglangKafkaPublisher $kafka,
    ) {}

    public function flush(string $workerId, int $limit = 50, int $lockSeconds = 30): int
    {
        $sent = 0;

        for ($i = 0; $i < $limit; $i++) {
            $message = $this->outbox->claimPending($workerId, $lockSeconds);

            if ($message === null) {
                break;
            }

            try {
                $payload = $message->payload;

                $this->kafka->publish(
                    (string) $message->topic,
                    $payload,
                    $message->key,
                );

                $this->outbox->markPublished($message);
                $sent++;
            } catch (Throwable $exception) {
                $this->outbox->markFailed($message, $exception->getMessage());
                $message->refresh();

                if ($message->dead_at !== null) {
                    Log::error('Order outbox message marked dead', [
                        'outbox_id' => $message->id,
                        'topic' => $message->topic,
                        'attempts' => $message->attempts,
                        'error' => $exception->getMessage(),
                    ]);
                } else {
                    Log::warning('Order outbox publish failed', [
                        'outbox_id' => $message->id,
                        'topic' => $message->topic,
                        'attempts' => $message->attempts,
                        'error' => $exception->getMessage(),
                        'retry_after' => $message->locked_until?->toIso8601String(),
                        'backoff_seconds' => $message->locked_until !== null
                            ? max(0, now()->diffInSeconds($message->locked_until, false))
                            : null,
                    ]);
                }
            }
        }

        return $sent;
    }
}
