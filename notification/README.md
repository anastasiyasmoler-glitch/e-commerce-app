# Notification Service

Email delivery and notification history for the platform.

## Overview

Consumes Kafka events, sends SMTP mail (Mailhog in development), persists delivery history in MongoDB, and exposes a read API for staff users via the Auth gateway.

Kafka runs in this service’s Docker Compose (`kafka:9092` on `microservices-net`). Topic data and consumer offsets persist on the **`kafka_data`** named volume — see [docs/kafka-broker.md](docs/kafka-broker.md) for wipe/restart behaviour (MESS-22). For production/fullstack use `docker-compose.fullstack.yml` / `docker-compose.release.yml` so **9092 is not published** on the host and **SASL** is required (`KAFKA_SASL_PASSWORD` shared with all clients).

## Stack

| Component | Technology |
| --- | --- |
| Runtime | PHP 8.5, Laravel 13 |
| Messaging | Apache Kafka, `longlang/phpkafka` |
| History | MongoDB 7 |
| Mail | SMTP → Mailhog (dev) |
| Edge | Nginx TLS, host port **8443** |

## Getting started

```bash
docker network create microservices-net   # once
cd notification
cp .env.example .env
docker compose up -d --build
```

| Endpoint | URL |
| --- | --- |
| HTTPS | `https://localhost:8443` |
| Mailhog UI | `http://localhost:8026` |
| Kafka (internal) | `kafka:9092` |

## Documentation

| File | Description |
| --- | --- |
| [docs/openapi.yaml](docs/openapi.yaml) | REST API specification |
| [docs/kafka-broker.md](docs/kafka-broker.md) | Broker compose, `kafka_data` volume, SASL |
| [docs/events.md](docs/events.md) | Kafka topics |
| [../docs/kafka-event-matrix.md](../docs/kafka-event-matrix.md) | Cross-service consumer matrix |
| [docs/architecture.md](docs/architecture.md) | Architecture diagrams |

## REST API

Staff roles (`admin`, `analyst`) via gateway identity headers (`X-Auth-User-*`); customers receive **403**.

| Method | Path | Description |
| --- | --- | --- |
| GET | `/api/notifications` | List logs; optional query `status`, `channel`, `recipient`, `from`, `to` (YYYY-MM-DD) |
| GET | `/api/notifications/{id}` | Single entry |
| POST | `/api/notifications/{id}/replay` | Re-queue DLQ entry (**admin** only) |

Through the Auth gateway: `https://localhost/api/notifications/*`. The gateway must set `X-Auth-User-*` after JWT validation (see [auth/docker/nginx/nginx.conf](../auth/docker/nginx/nginx.conf)).

## Docker services

Dev compose bind-mounts the repo and uses a **named `vendor` volume** so `composer install` is not repeated on every container start. That volume can go stale after dependency changes; run `docker compose run --rm back composer install` or remove the volume. With **`COMPOSE_RELEASE=1`** (`docker-compose.release.yml`), the vendor volume is **not** mounted — use a rebuilt image or install dependencies in the image build.

| Service | Purpose |
| --- | --- |
| `kafka` | Message broker |
| `consumer` | `kafka:consume-notifications` |
| `dlq-consumer` | `kafka:consume-notifications-dlq` |
| `queue` | `queue:work` (SMTP jobs) |
| `mongo` | Notification history |
| `back` | Laravel API |
| `nginx` | TLS |
| `mail` | Mailhog |

## Configuration

See `.env.example` (`KAFKA_*`, MongoDB, mail, `TRUSTED_PROXIES` when behind the gateway).

### Queue driver (ORDE-17)

SMTP delivery runs on the Laravel queue (`SendNotificationEmailJob`). Dev compose starts a dedicated `queue` service (`queue:work`).

| Variable | Dev default | Notes |
| --- | --- | --- |
| `QUEUE_CONNECTION` | `database` | Jobs table in the service SQL database (see `config/queue.php`). |
| `KAFKA_MAX_ATTEMPTS` | `3` | Maps to job `$tries` and exponential backoff from `KAFKA_BACKOFF_BASE_MS`. |

For local tests, `QUEUE_CONNECTION=sync` in `.env` runs jobs inline. Production should use `database` or Redis with a worker container; do not route notification email through the Kafka consumer process.

## Testing

```bash
cd notification
composer install
cp .env.example .env && php artisan key:generate
php vendor/bin/phpunit
```

CI: `.github/workflows/notification.yml`.
