# Order Service

Order lifecycle, payments, and checkout orchestration.

## Overview

Manages customer orders, local product snapshots, Stripe payments, and saga steps over Kafka. Uses PostgreSQL with an outbox for reliable event publishing. Checkout UI is in the monorepo Frontend application.

REST clients reach this service through the **Auth gateway** (`/api/orders*`), which validates JWT and forwards signed `X-Gateway-*` identity headers — Order does not call Auth `GET /me` per request.

## Stack

| Component | Technology |
| --- | --- |
| Runtime | PHP 8.5, Laravel 13 |
| Database | PostgreSQL 16 |
| Cache | Redis (Laravel cache only) |
| Idempotency | PostgreSQL (`order_idempotency_keys`, same DB transaction as the order — not Redis) |
| Payments | Stripe (test mode) |
| Messaging | Kafka, outbox relay |
| Observability | `ecommerce/observability` package — HTTP Prometheus metrics (`RecordHttpMetrics`), `/healthz`, `/readyz`, `/metrics`, OTLP tracing (`TRACING_*` in `.env.example`) |
| Edge | Nginx TLS, host port **8445** |

## Getting started

```bash
docker network create microservices-net   # once
cd notification && docker compose up -d kafka
cd ../order
cp .env.example .env
docker compose up -d --build
```

| Endpoint | URL |
| --- | --- |
| API (direct) | `https://localhost:8445` |
| Gateway | `https://localhost/api/orders` |
| OpenAPI | `/docs`, [docs/openapi.yaml](docs/openapi.yaml) |
| Webhook | `POST /webhooks/stripe` (signature verified, no JWT) |

Optional: `docker compose --profile stripe up` for Stripe CLI forwarding.

## Documentation

| File | Description |
| --- | --- |
| [docs/openapi.yaml](docs/openapi.yaml) | REST API |
| [docs/events.md](docs/events.md) | Kafka topics |
| [docs/architecture.md](docs/architecture.md) | Architecture diagrams |
| [docs/state-transitions.md](docs/state-transitions.md) | Allowed order status edges |

## REST API

| Method | Path | Description |
| --- | --- | --- |
| POST | `/orders` | Create order (`Idempotency-Key` header) |
| GET | `/orders` | List orders (own or all for staff) |
| GET | `/orders/{id}` | Order detail |
| POST | `/orders/{id}/cancel` | Cancel before shipment |
| POST | `/orders/{id}/ship` | Mark shipped (staff) |
| POST | `/orders/{id}/complete` | Mark completed (staff) |

## Docker services

| Service | Purpose |
| --- | --- |
| `sql`, `redis` | PostgreSQL state + idempotency keys; Redis cache only |
| `back` | Laravel API |
| `consumer` | Kafka consumer |
| `outbox-relay` | Publish outbox to Kafka |
| `scheduler` | Runs `saga:expire-stale-orders` every five minutes (`schedule:work`) |
| `nginx` | TLS |

## Testing

```bash
cd order
composer install
cp .env.example .env && php artisan key:generate
php vendor/bin/phpunit
```

Default CI runs unit and feature tests on SQLite. **Integration** tests (`tests/Integration`, PHPUnit group `integration`) require PostgreSQL:

```bash
export RUN_ORDER_INTEGRATION=1
export DB_CONNECTION=pgsql
export DB_HOST=127.0.0.1
export DB_PORT=5432
export DB_DATABASE=orders
export DB_USERNAME=marketplace
export DB_PASSWORD=marketplace
php artisan migrate --force
php vendor/bin/phpunit --group integration
```

CI: `.github/workflows/order.yml`.

## Messaging note

Course specs may mention RabbitMQ; this monorepo uses **Apache Kafka** with the same event names (`order.created`, `stock.reserved`, etc.). Kafka runs in the Notification compose; Order connects via `microservices-net`.
