# Kafka events

Consumer group: `analytics-service-group`. Command: `php artisan kafka:consume-analytics`.

## Consumed topics

Each message is stored in ClickHouse `events_raw` with `event_id`, topic, JSON payload, and `occurred_at` (from the producer envelope when present).

Ingest is at-least-once. The consumer skips rows when the same `(topic, event_id)` is already present, and `ReplacingMergeTree` collapses accidental duplicates on merge.

| Topic | Typical source |
| --- | --- |
| `user.registered` | Auth |
| `order.created` | Order |
| `order.paid` | Order |
| `order.shipped` | Order |
| `order.completed` | Order |
| `order.cancelled` | Order |
| `search.performed` | Search |

Payload shape follows the producing service (full JSON document preserved in `events_raw`).

## Published topics

Analytics does not publish Kafka events.

## Rollups

Materialized views aggregate `events_raw` into daily tables (`registrations_daily`, `orders_daily`, `search_daily`, etc.). Report APIs read rollup tables, not raw Kafka payloads directly.

## Message format

UTF-8 JSON record values. Producers should include `event_id`, `occurred_at`, and `schema_version` (see shared `ecommerce-kafka-consume` envelope). Ingest calls `KafkaEventEnvelope::stamp()` when fields are missing so both the ClickHouse columns and stored JSON carry `event_id` and `occurred_at`.

`user.registered` and other topics: plaintext `email` and `name` are hashed before storage (`email_hash`, `name_hash`). For rows ingested before hashing, run `05_gdpr_redact_legacy_pii.sql` (see [clickhouse-migrations.md](clickhouse-migrations.md)).
