# ClickHouse schema changes

Init scripts under `docker/clickhouse/init/` run only when the ClickHouse data volume is empty (first container start).

## Applying scripts on an existing volume

Run additional `*.sql` files manually against the live database, for example:

```bash
docker compose exec clickhouse clickhouse-client --queries-file /docker-entrypoint-initdb.d/05_gdpr_redact_legacy_pii.sql
```

Or from the host:

```bash
clickhouse-client --host 127.0.0.1 --port 8123 --queries-file analytics/docker/clickhouse/init/05_gdpr_redact_legacy_pii.sql
```

| Script | Purpose |
| --- | --- |
| `01_schema.sql` | `events_raw` and base objects |
| `02_rollups.sql` | Materialized views into `*_daily` |
| `03_backfill_rollups.sql` | One-time rollup backfill when rollups were added later |
| `04_orders_fulfillment_columns.sql` | Fulfillment columns on `orders_daily` |
| `05_gdpr_redact_legacy_pii.sql` | Hash plaintext `email` / `name` in legacy `events_raw` rows (GDPR) |

`05_*` inserts redacted copies with a newer `ingested_at` so `ReplacingMergeTree` keeps the hashed payload on merge. New Kafka ingest already hashes PII in `AnalyticsEventIngestService` before insert.

There is no automated migration runner in CI: apply new SQL manually on existing volumes (commands above). Fresh volumes re-run `docker/clickhouse/init/*.sql` in order.

**Revenue:** `/analytics/orders` reports **net** revenue from `events_raw` (paid minus the same `order_id` on `order.cancelled` in the range). `orders_daily.revenue_cents` rollups remain gross paid totals until a follow-up migration.
