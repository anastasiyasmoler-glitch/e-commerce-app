<?php

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Jobs\SendNotificationEmailJob;
use App\Mail\OrderCancelledMail;
use App\Mail\OrderCompletedMail;
use App\Mail\OrderConfirmedMail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderPaymentFailedMail;
use App\Mail\OrderShippedMail;
use App\Mail\UserRegisteredMail;
use App\Models\NotificationLog;
use App\Repositories\Contracts\NotificationLogRepositoryInterface;
use App\Support\NotificationDedupeKey;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Mailable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class NotificationDispatchService
{
    public function __construct(
        private NotificationLogRepositoryInterface $logs,
        private Mailer $mailer,
        private KafkaPublisherInterface $kafka,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(string $event, string $recipient, array $payload, bool $skipDlqPublish = false): NotificationLog
    {
        $this->assertKnownEvent($event);

        if ($event === 'order.confirmed' && isset($payload['order_id'])) {
            $paidDedupe = NotificationDedupeKey::forEvent('order.paid', $recipient, $payload);
            $paidExisting = $this->logs->findInFlightOrSentByDedupeKey($paidDedupe);

            if ($paidExisting !== null) {
                return $paidExisting;
            }
        }

        $dedupeKey = NotificationDedupeKey::forEvent($event, $recipient, $payload);
        $existing = $this->logs->findInFlightOrSentByDedupeKey($dedupeKey);

        if ($existing !== null) {
            return $existing;
        }

        $log = $this->logs->createPending($event, 'email', $recipient, $payload, $dedupeKey);

        try {
            SendNotificationEmailJob::dispatch((string) $log->getKey(), $skipDlqPublish)->afterCommit();
        } catch (Throwable $exception) {
            $this->logs->markFailed($log, 'Failed to enqueue email job: '.$exception->getMessage());

            throw $exception;
        }

        return $log;
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @deprecated Prefer enqueue(); kept for unit tests that assert sync mail attempts.
     */
    public function dispatch(string $event, string $recipient, array $payload): NotificationLog
    {
        $this->assertKnownEvent($event);

        $dedupeKey = NotificationDedupeKey::forEvent($event, $recipient, $payload);
        $existing = $this->logs->findInFlightOrSentByDedupeKey($dedupeKey);

        if ($existing !== null) {
            return $existing;
        }

        $log = $this->logs->createPending($event, 'email', $recipient, $payload, $dedupeKey);
        $maxAttempts = max(1, (int) config('kafka.max_attempts'));

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $this->sendMailable($event, $recipient, $payload);

                return $this->logs->markSent($log);
            } catch (Throwable $exception) {
                $log = $this->logs->markFailed($log, $exception->getMessage());

                if ($attempt === $maxAttempts) {
                    $log = $this->logs->markDlq($log);
                    $this->tryPublishDlq($event, $recipient, $payload, $log);

                    return $log;
                }

                if (app()->runningUnitTests()) {
                    usleep($this->backoffMicroseconds($attempt));
                }
            }
        }

        return $log;
    }

    public function deliver(string $notificationLogId): void
    {
        $log = $this->logs->findById($notificationLogId);

        if ($log === null) {
            throw new RuntimeException("Notification log [{$notificationLogId}] not found.");
        }

        try {
            $this->sendMailable(
                (string) $log->event,
                (string) $log->recipient,
                (array) $log->payload,
            );
            $this->logs->markSent($log);
        } catch (Throwable $exception) {
            $this->logs->markFailed($log, $exception->getMessage());

            throw $exception;
        }
    }

    public function afterDeliveryFailed(string $notificationLogId, bool $skipDlqPublish): void
    {
        $log = $this->logs->findById($notificationLogId);

        if ($log === null) {
            return;
        }

        $log = $this->logs->markDlq($log);

        if ($skipDlqPublish) {
            return;
        }

        $this->tryPublishDlq(
            (string) $log->event,
            (string) $log->recipient,
            (array) $log->payload,
            $log,
        );
    }

    public function replayNotificationLog(string $notificationLogId): NotificationLog
    {
        $log = $this->logs->findById($notificationLogId);

        if ($log === null) {
            throw new RuntimeException("Notification log [{$notificationLogId}] not found.");
        }

        if (! $log->is_dlq) {
            throw new InvalidArgumentException('Only notifications moved to DLQ can be replayed.');
        }

        $this->logs->resetForReplay($log);
        SendNotificationEmailJob::dispatch($notificationLogId, skipDlqPublish: true);

        return $log->fresh() ?? $log;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function replayFromDlq(array $body): void
    {
        $logId = (string) ($body['notification_log_id'] ?? '');
        $event = (string) ($body['event'] ?? '');
        $recipient = (string) ($body['recipient'] ?? '');
        $payload = $body['payload'] ?? [];

        if ($event === '' || $recipient === '' || ! is_array($payload)) {
            throw new InvalidArgumentException('DLQ message is missing event, recipient, or payload.');
        }

        if ($logId !== '') {
            $existing = $this->logs->findById($logId);
            if ($existing !== null) {
                $this->replayNotificationLog($logId);

                return;
            }
        }

        $this->enqueue($event, $recipient, $payload, skipDlqPublish: true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function tryPublishDlq(string $event, string $recipient, array $payload, NotificationLog $log): void
    {
        try {
            $this->kafka->publish((string) config('kafka.dlq.topic'), [
                'event' => $event,
                'recipient' => $recipient,
                'payload' => $payload,
                'notification_log_id' => (string) $log->getKey(),
            ]);
        } catch (Throwable $exception) {
            $this->logs->noteDlqPublishFailure(
                $log,
                'Delivery exhausted; DLQ publish failed: '.$exception->getMessage(),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendMailable(string $event, string $recipient, array $payload): void
    {
        $mailable = $this->mailableFor($event, $payload);
        $mailable->to($recipient);
        $this->mailer->send($mailable);
    }

    private function assertKnownEvent(string $event): void
    {
        if (! in_array($event, config('kafka.topics'), true)) {
            throw new InvalidArgumentException("Unknown notification event [{$event}].");
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function mailableFor(string $event, array $payload): Mailable
    {
        return match ($event) {
            'user.registered' => new UserRegisteredMail($payload),
            'order.paid' => new OrderPaidMail($payload),
            'order.confirmed' => new OrderConfirmedMail($payload),
            'order.cancelled' => new OrderCancelledMail($payload),
            'order.payment_failed' => new OrderPaymentFailedMail($payload),
            'order.shipped' => new OrderShippedMail($payload),
            'order.completed' => new OrderCompletedMail($payload),
            default => throw new InvalidArgumentException("Unknown notification event [{$event}]."),
        };
    }

    private function backoffMicroseconds(int $failedAttempt): int
    {
        $baseMs = max(0, (int) config('kafka.backoff_base_ms'));

        return $baseMs * (2 ** ($failedAttempt - 1)) * 1000;
    }
}
