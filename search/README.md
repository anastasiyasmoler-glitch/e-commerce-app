# Search Service

Full-text search and faceted product discovery.

## Overview

Go HTTP service indexing catalog Kafka events into OpenSearch. Serves public search queries with optional Redis caching and publishes search analytics events.

**Indexing:** drafts and `is_published: false` updates remove (or skip) product documents; the public API filters unpublished rows. **Consumer:** new groups start at `FirstOffset` (env-configurable); handler failures retry with backoff and commit only after success (see `internal/kafka/consumer.go`). **`search.performed`** is published asynchronously after the HTTP response (`RequireOne` acks). **Ops:** `/metrics` may require `METRICS_BEARER_TOKEN`; public `GET /search` rate limits are configurable via `SEARCH_RATE_LIMIT_PER_MINUTE` (default **120**, same default as Catalog `CATALOG_RATE_LIMIT_PER_MINUTE`).

## Stack

| Component | Technology |
| --- | --- |
| Runtime | Go 1.24 |
| Search engine | OpenSearch 2.x |
| Cache | Redis |
| Messaging | Kafka consumer and producer |
| Edge | Nginx TLS, host port **8446** |

## Getting started

```bash
docker network create microservices-net   # once
cd notification && docker compose up -d kafka
cd ../catalog && docker compose up -d    # catalog outbox → Kafka
cd ../search
cp .env.example .env
docker compose up -d --build
```

| Endpoint | URL |
| --- | --- |
| Health | `https://localhost:8446/healthz`, `/readyz` |
| Search | `https://localhost:8446/search` or gateway `/api/search` |
| OpenAPI | [docs/openapi.yaml](docs/openapi.yaml) |

## Documentation

| File | Description |
| --- | --- |
| [docs/openapi.yaml](docs/openapi.yaml) | Search API |
| [docs/events.md](docs/events.md) | Kafka topics |
| [docs/architecture.md](docs/architecture.md) | Architecture diagrams |

## Code layout (layering)

| Layer | Packages | Responsibility |
| --- | --- | --- |
| Entrypoints | `cmd/server`, `cmd/consumer` | Wire config, OpenSearch bootstrap (`opensearch.BootstrapIndices`), start HTTP or Kafka consumer + optional `METRICS_ADDR` |
| HTTP | `internal/httpapi` | Routes, `/healthz`, `/readyz`, `/metrics`, `/search`, rate limits, Prometheus middleware (`router_test.go` covers readyz/metrics) |
| Indexing | `internal/indexing`, `internal/kafka` | Catalog event → document mapping, consumer retry/commit |
| Search engine | `internal/opensearch` | Index mapping, queries, readiness probe |
| Domain read model | `internal/search` | Search service implementation used by HTTP layer |

**SEAR-19 note:** OpenSearch client bootstrap lives in `internal/opensearch` and is invoked from `cmd/*` only. A full decoupling of `internal/search` from Kafka types is still out of scope; event-driven indexing remains in `cmd/consumer` + `internal/indexing`.

## Search API

Public `GET /search` (no JWT). Typical query parameters:

| Parameter | Description |
| --- | --- |
| `q` | Full-text query |
| `store_id` | Optional store filter (recommended for storefront) |
| `category_id`, filters | Facets and attributes |
| `page`, `per_page`, `sort` | Pagination and sort |

## Docker services

| Service | Purpose |
| --- | --- |
| `opensearch` | Index |
| `redis` | Response cache |
| `back` | HTTP API |
| `consumer` | Kafka → OpenSearch indexer |
| `nginx` | TLS |

## Testing

Default CI runs unit tests (`go test ./...`). Integration tests (`test/integration`, build tag `integration`) use OpenSearch, Kafka, and Redis:

```bash
export OPENSEARCH_URL=http://127.0.0.1:9200
export KAFKA_BROKERS=127.0.0.1:9092
export REDIS_ADDR=127.0.0.1:6379
go test -tags=integration ./test/integration/... -count=1
```

Coverage includes Kafka consumer → OpenSearch indexing, `search.performed` publish, repeated product updates (idempotent upsert), and Redis search result cache.

Load tests: `loadtests/`. CI: `.github/workflows/search.yml`.
