<?php

declare(strict_types=1);

namespace App\Services;

use App\Infrastructure\ClickHouseClientFactory;
use Carbon\CarbonImmutable;
use Ecommerce\KafkaConsume\KafkaEventEnvelope;
use Illuminate\Support\Str;
use JsonException;

class AnalyticsEventIngestService
{
    public function __construct(
        private readonly ClickHouseClientFactory $clickHouse,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $topic, array $payload): void
    {
        $payload = KafkaEventEnvelope::stamp($payload);
        $occurredAt = $this->resolveOccurredAt($payload);
        $payload = $this->redactSensitiveFields($topic, $payload);

        try {
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \InvalidArgumentException('Event payload must be JSON-serializable.', 0, $exception);
        }

        $eventId = isset($payload['event_id']) && is_string($payload['event_id']) && $payload['event_id'] !== ''
            ? $payload['event_id']
            : (string) Str::uuid();

        if ($this->eventAlreadyStored($eventId, $topic)) {
            return;
        }

        $this->insertEventRow($eventId, $topic, $encoded, $occurredAt);
    }

    /**
     * @param  list<array{topic: string, payload: array<string, mixed>}>  $events
     */
    public function handleMany(array $events): void
    {
        if ($events === []) {
            return;
        }

        $rows = [];

        foreach ($events as $event) {
            $topic = $event['topic'];
            $payload = KafkaEventEnvelope::stamp($event['payload']);
            $occurredAt = $this->resolveOccurredAt($payload);
            $payload = $this->redactSensitiveFields($topic, $payload);

            try {
                $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new \InvalidArgumentException('Event payload must be JSON-serializable.', 0, $exception);
            }

            $eventId = isset($payload['event_id']) && is_string($payload['event_id']) && $payload['event_id'] !== ''
                ? $payload['event_id']
                : (string) Str::uuid();

            if ($this->eventAlreadyStored($eventId, $topic)) {
                continue;
            }

            $rows[] = [$eventId, $topic, $encoded, $occurredAt->format('Y-m-d H:i:s.u')];
        }

        if ($rows === []) {
            return;
        }

        $this->clickHouse->make()->insert('events_raw', $rows, ['event_id', 'topic', 'payload', 'occurred_at']);
    }

    private function insertEventRow(string $eventId, string $topic, string $encoded, CarbonImmutable $occurredAt): void
    {
        $this->clickHouse->make()->insert('events_raw', [
            [$eventId, $topic, $encoded, $occurredAt->format('Y-m-d H:i:s.u')],
        ], ['event_id', 'topic', 'payload', 'occurred_at']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveOccurredAt(array $payload): CarbonImmutable
    {
        $raw = $payload['timestamp'] ?? $payload['occurred_at'] ?? $payload['created_at'] ?? null;

        if (is_string($raw) && $raw !== '') {
            return CarbonImmutable::parse($raw);
        }

        return CarbonImmutable::now('UTC');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redactSensitiveFields(string $topic, array $payload): array
    {
        $redacted = $payload;
        unset($redacted['password'], $redacted['phone']);

        if (isset($redacted['name']) && is_string($redacted['name']) && trim($redacted['name']) !== '') {
            $redacted['name_hash'] = hash('sha256', strtolower(trim($redacted['name'])));
            unset($redacted['name']);
        }

        if (isset($redacted['email']) && is_string($redacted['email']) && $redacted['email'] !== '') {
            $redacted['email_hash'] = hash('sha256', strtolower($redacted['email']));
            unset($redacted['email']);
        }

        return $redacted;
    }

    private function eventAlreadyStored(string $eventId, string $topic): bool
    {
        $row = $this->clickHouse->make()->select(
            <<<'SQL'
            SELECT count() AS total
            FROM events_raw
            WHERE event_id = {event_id:UUID}
              AND topic = {topic:String}
            SQL,
            [
                'event_id' => $eventId,
                'topic' => $topic,
            ],
        )->fetchOne();

        return (int) ($row['total'] ?? 0) > 0;
    }
}
