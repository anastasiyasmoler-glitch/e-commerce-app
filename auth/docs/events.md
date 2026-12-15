# Kafka events

Auth publishes domain events to Kafka. Configuration: `config/kafka.php`, `KAFKA_BROKERS`, `KAFKA_USER_REGISTERED_TOPIC`.

## Published topics

### `user.registered`

Published when a new user account is created via `POST /register`.

**Producer:** `App\Jobs\PublishUserRegisteredJob` (dispatched from `PublishUserRegisteredToKafka` on `Registered`, `afterCommit`, up to 5 tries with exponential backoff)  
**Trigger:** Laravel `Registered` event

**Payload (JSON value):**

```json
{
  "event_id": "3f2504e0-4f89-11d3-9a0c-0305e82c3301",
  "occurred_at": "2026-10-29T12:00:00Z",
  "schema_version": 1,
  "event": "user.registered",
  "user_id": 42,
  "email": "user@example.com",
  "name": "Jane Customer"
}
```

| Field | Type | Description |
| --- | --- | --- |
| `event_id` | string | Unique id (UUID) stamped by `KafkaEventEnvelope` |
| `occurred_at` | string | UTC timestamp (`Y-m-d\TH:i:s\Z`) |
| `schema_version` | integer | Payload contract version (default `1`) |
| `event` | string | Event name |
| `user_id` | integer | User primary key |
| `email` | string | Email address |
| `name` | string | Display name |

`POST /login` for an existing account does not emit this event.

## Consumed topics

Auth does not consume Kafka topics.

## Message format

Records use UTF-8 JSON objects as the message value. Topic name identifies the event type. Producers stamp the shared envelope via `Ecommerce\KafkaConsume\KafkaEventEnvelope::stamp()`.

Publishing is **at-least-once** (Laravel queue job retries on broker failure). Downstream consumers must treat duplicate deliveries as idempotent.