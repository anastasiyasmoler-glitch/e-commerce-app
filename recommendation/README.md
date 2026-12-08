# Recommendation Service

AI-assisted product discovery and conversational recommendations.

## Overview

Builds a local catalog projection and vector index from Kafka events, answers natural-language shopping queries using Gemini embeddings and Qdrant similarity search, with conversation history stored in PostgreSQL.

## Stack

| Component | Technology |
| --- | --- |
| Runtime | PHP 8.5, Laravel 13 |
| Projection DB | PostgreSQL 16 |
| Vector index | Qdrant |
| LLM | Google Gemini API |
| Messaging | Kafka consumer |
| Edge | Nginx TLS, host port **8448** |

## Getting started

```bash
docker network create microservices-net   # once
cd notification && docker compose up -d kafka
cd ../recommendation
cp .env.example .env
# set GEMINI_API_KEY
sh docker/nginx/generate-certs.sh   # dev TLS; keys stay out of git (see ../docs/development-tls-certs.md)
docker compose up -d --build
```

Prometheus HTTP counters: `GET /metrics` (same path on direct nginx port). Requires `ecommerce/observability` middleware in the app bootstrap.

| Endpoint | URL |
| --- | --- |
| Health | `https://localhost:8448/recommendations/health` |
| Gateway | `https://localhost/api/recommendations/*` |
| OpenAPI | `/docs`, [docs/openapi.yaml](docs/openapi.yaml) |
| Qdrant | `http://localhost:6333` |

## Documentation

| File | Description |
| --- | --- |
| [docs/openapi.yaml](docs/openapi.yaml) | Chat and conversation API |
| [docs/events.md](docs/events.md) | Kafka topics |
| [../docs/kafka-event-matrix.md](../docs/kafka-event-matrix.md) | Cross-service consumer matrix |
| [docs/architecture.md](docs/architecture.md) | Architecture diagrams |

## REST API

| Method | Path | Description |
| --- | --- | --- |
| POST | `/recommendations/chat` | Chat turn with product suggestions |
| GET | `/recommendations/conversations/{id}` | Conversation history |
| DELETE | `/recommendations/conversations/{id}` | Delete conversation |
| POST | `/recommendations/reindex` | Rebuild vectors (admin) |

Rate limits and schemas: OpenAPI.

## Indexing

1. Consume catalog Kafka events → upsert `catalog_product_projections`.
2. Build embedding text → Gemini `embed` with task type **`RETRIEVAL_DOCUMENT`** → upsert Qdrant collection `catalog_products`.
3. Chat: extract filters → query embed with **`RETRIEVAL_QUERY`** → vector search (payload indexes on `store_id`, `is_published`, `in_stock`) → verify against local projection → LLM reply.

Collection creation and Qdrant payload indexes run once per process (not on every upsert/search). See `QdrantProductVectorRepository`.

## Chat safety

- User text is wrapped in `<<<USER>>>` blocks and sanitized (`UserPromptSanitizer`).
- Gemini `generateContent` uses a separate **system instruction** from `user_boundary_rules.txt` (prompt injection hardening).

## Docker services

| Service | Purpose |
| --- | --- |
| `postgres`, `qdrant` | Projection and vectors |
| `back`, `nginx` | API |
| `consumer` | `kafka:consume-catalog-index` |

Production-style deploy: `COMPOSE_RELEASE=1` with `docker-compose.release.yml` unpublishes Postgres/Qdrant/nginx on the host, pins `APP_DEBUG=false`, and mounts only `.env` plus runtime dirs (no PHP source bind-mount). TLS certs are generated in the nginx image entrypoint — see `docker-compose.release.yml` and [docs/development-tls-certs.md](../docs/development-tls-certs.md).

## Testing

```bash
cd recommendation
composer install
cp .env.example .env && php artisan key:generate
# set GEMINI_API_KEY; default GEMINI_MODEL=gemini-3.5-flash-lite (cheap text on free tier). Embeddings: gemini-embedding-001 — reindex calls embed once per product (easy to hit the daily free embed cap).
php artisan test
```

Integration suite: set `RECOMMENDATION_INTEGRATION_TESTS=1` with PostgreSQL and Qdrant reachable. Kafka ingest test also needs `KAFKA_BROKERS` (CI provides both).

```bash
export RECOMMENDATION_INTEGRATION_TESTS=1
export RECOMMENDATION_TEST_DB_HOST=127.0.0.1
export RECOMMENDATION_TEST_DB_PORT=5435
export QDRANT_HOST=127.0.0.1
export QDRANT_PORT=6333
export KAFKA_BROKERS=127.0.0.1:9092
php artisan test --testsuite=Integration
```

CI: `.github/workflows/recommendation.yml`.
