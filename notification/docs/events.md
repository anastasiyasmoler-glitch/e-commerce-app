# Kafka events

Configuration: `config/kafka.php`. Consumer group: `notification-service-group`.

## Consumed topics

| Topic | Handler | Email |
| --- | --- | --- |
| `user.registered` | Welcome | UserRegisteredMail |
| `order.paid` | Ack only (no mail; see `order.confirmed`) | — |
| `order.confirmed` | Order confirmed | OrderConfirmedMail |
| `order.cancelled` | Order cancelled | OrderCancelledMail |
| `order.payment_failed` | Card/network decline (order stays retryable) | OrderPaymentFailedMail |
| `order.shipped` | Order shipped | OrderShippedMail |
| `order.completed` | Order delivered | OrderCompletedMail |

Payload JSON must include `email` or `recipient` for routing (Order publishes `email` on all `order.*` facts). Additional fields are passed to Blade templates (order id, names, etc., per event).

Kafka events use the shared envelope (`event_id`, `occurred_at`, `schema_version`). The consumer commits offsets only after successful handling, retries on failure, and may publish to a service DLQ topic (see `ecommerce-kafka-consume`).

Order payment publishes **both** `order.paid` and `order.confirmed` in one DB transaction. The consumer **ignores** `order.paid` and sends a single **OrderConfirmedMail** on `order.confirmed` (SAGA-25 / ORDE-11). Duplicate Kafka deliveries are deduped by `dedupe_key` on pending/sent logs (MESS-31).

SMTP jobs use `SendNotificationEmailJob` with exponential backoff from `KAFKA_BACKOFF_BASE_MS` (milliseconds doubled per attempt, minimum 1 s between tries).

Email delivery: up to `KAFKA_MAX_ATTEMPTS` (default 3) via Laravel queue with exponential backoff (milliseconds from `KAFKA_BACKOFF_BASE_MS`). Duplicate Kafka deliveries are suppressed by **dedupe key** on `NotificationLog`. Failed SMTP after retries is recorded in MongoDB and may be published to `notifications.dlq`.

## Published topics

| Topic | When |
| --- | --- |
| `notifications.dlq` | After max SMTP retry attempts (`KAFKA_DLQ_TOPIC`) |

## Message format

Record values are UTF-8 JSON objects. Event-specific fields mirror the producing service’s contract (see Auth, Order documentation).

## Consumed by

This service does not expose consumed topics to other apps; it is a terminal consumer for the listed mail triggers.
