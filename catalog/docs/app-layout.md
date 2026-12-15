# Catalog `app/` layout

Catalog follows Handler → Service → Repository layering (`backend.mdc`). This document maps folders under `catalog/app/`; it does not require a big-bang refactor of legacy paths.

| Path | Role |
| --- | --- |
| `Http/Controllers`, `Http/Requests`, `Http/Middleware`, `Http/Resources` | HTTP handlers and API shaping |
| `Filament/` | Gateway-backed admin UI (not the shared Admin SPA) |
| `Services/` | Use cases: stock reservation, outbox relay, catalog read cache, store deletion |
| `Repositories/` | Persistence adapters (Eloquent implementations + contracts) |
| `Observers/` | Thin Eloquent hooks: validation, cache invalidation, enqueue Kafka facts via publishers |
| `Support/` | **Kafka event payload builders** (`ProductEventPayload`, `CategoryEventPayload`, `StockEventPayload`), envelope helpers, public image URLs |
| `Kafka/` | Broker adapters (`OutboxKafkaPublisher`, test `ArrayKafkaPublisher`) |
| `Models/` | Eloquent entities; `Product::toEventPayload()` delegates to `ProductEventPayload` for backward compatibility |
| `Console/Commands/` | Outbox relay, consumers, demo seed |
| `Exceptions/` | Domain stock errors surfaced to HTTP |
| `Contracts/` | Publisher and cross-layer interfaces |

## Event contracts (CATA-21)

Observers must not assemble topic JSON by hand. They call `App\Support\*EventPayload` builders (or `ProductEventPayload::full` for product facts). Payload shapes are documented in [events.md](events.md) and mirrored in Recommendation contract fixtures.

## `strict_types` (CATA-22 / TOOL-16)

New and meaningfully edited PHP under `app/` uses `declare(strict_types=1);`. Repo-wide migration is incremental only — see [../../docs/php-strict-types-policy.md](../../docs/php-strict-types-policy.md).

## Observability (CATA-23)

HTTP metrics and OTLP tracing come from the monorepo package `packages/ecommerce-observability` (`ecommerce/observability` in Composer). Catalog wires `RecordHttpMetrics` in `bootstrap/app.php`; routes `/healthz`, `/readyz`, `/metrics` are registered by the package service provider. Configure tracing via `TRACING_OTLP_ENDPOINT` and `TRACING_SYNC_EXPORT` in `.env` (see `.env.example`).