# ecommerce/observability

Shared Laravel package: HTTP Prometheus metrics, `/healthz`, `/readyz`, `/metrics`, and optional OTLP tracing.

## HTTP metrics

- Middleware `RecordHttpMetrics` increments counters in the cache store (typically Redis).
- If the cache backend fails, recording is skipped and `metrics_cache_backend_failures_total` increments (per PHP worker). Responses are never failed because of metrics.

## Tracing (SAGA-20)

Configure in each service `.env`:

| Variable | Purpose |
|---|---|
| `TRACING_OTLP_ENDPOINT` | Jaeger OTLP HTTP endpoint (empty disables export) |
| `TRACING_SERVICE_NAME` | Span service name (defaults to `APP_NAME`) |
| `TRACING_SYNC_EXPORT` | When `true`, OTLP export runs synchronously on each HTTP response; keep **`false`** in dev and most production APIs to avoid blocking on Jaeger latency |

`config/tracing.php` documents the same keys. Package tests cover `sync_export=false` (no outbound OTLP during the request).

## Securing `/metrics` (SECU-20)

The package middleware `RestrictMetricsToInternalClients` allows loopback and RFC1918 clients only. Pair with nginx `location = /metrics` ACLs on each service (`order/docker/nginx/nginx.conf` pattern) so only Prometheus on the Docker network can scrape.