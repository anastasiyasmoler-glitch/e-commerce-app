# E-commerce monorepo

Microservices e-commerce platform for local development. Nine applications: **Auth**, **Notification**, **Catalog**, **Order**, **Recommendation**, **Search**, **Analytics**, customer **Frontend**, and shared **Admin**. Catalog also ships **Filament** admin UI inside the Catalog service (`/catalog-admin` via gateway), not the Admin SPA.

## Architecture

| Channel | Flow |
| --- | --- |
| **HTTP (people)** | Frontend or Admin → **Auth gateway** (`https://localhost`, JWT) → backend service |
| **Events** | **Kafka** on `microservices-net` (broker in Notification compose). No request/response over the broker. |

Each backend service has its own compose under `<service>/docker-compose.yml`. For **full-stack local deploy (platform spec)**, use the repo root entry point (`./scripts/fullstack.sh` or root `docker-compose.yml` orchestrator profile). With `*/docker-compose.fullstack.yml`, the **only backend edge ports on the host** are **Auth gateway :80 / :443**, **Auth Mailhog :8025**, and **Notification Mailhog :8026**; per-service nginx (`:8443`–`:8448`) and databases stay on the Docker network. **Observability** adds **Grafana :3000**, **Prometheus :9090**, and **Jaeger :16686** on `127.0.0.1` (see [observability/README.md](observability/README.md)). Production/fullstack also uses `docker-compose.release.yml` (SASL Kafka, no host broker port, `ports: !reset`). Topic ↔ consumer map: [docs/kafka-event-matrix.md](docs/kafka-event-matrix.md).

```bash
chmod +x scripts/fullstack.sh scripts/vm-deploy.sh   # once
./scripts/fullstack.sh up       # all backends
./scripts/fullstack.sh down
./scripts/fullstack.sh status
```

**VM deploy (VirtualBox / VPS):** [Deployer](https://deployer.org/) — `composer install`, copy `.env.deploy.example` → `.env.deploy`, `set -a && source .env.deploy && set +a`, then `vendor/bin/dep deploy production` (root `deploy.php`). Fallback on the VM: `./scripts/vm-deploy.sh`. Set `FULLSTACK_NO_BUILD=1` in `.env.deploy` to skip `docker compose --build` when images are already on the VM (`fullstack.sh` runs `compose pull` first when that flag is set). With `COMPOSE_USE_GHCR=1`, set `GHCR_IMAGE_*` in `.env.deploy` (auth, catalog, order, notification, search, analytics, recommendation; optional `GHCR_IMAGE_STOREFRONT` / `GHCR_IMAGE_ADMIN` when `COMPOSE_SPA=1`) — `deploy.php` forwards every non-empty `GHCR_IMAGE_*` to `fullstack.sh` so `docker-compose.ghcr.yml` pins CI images from `ghcr.io`. Add `COMPOSE_RELEASE=1` to apply `docker-compose.release.yml` (mount only `.env` and writable dirs, not the whole git tree).

Single-service development (direct ports `8444`–`8448`, local Postgres on host, etc.) — drop the fullstack overlay:

```bash
cd catalog && docker compose up -d --build
```

Create the shared network once (the fullstack script also creates it):

```bash
docker network create microservices-net
```

Start **Kafka** before consumers that need it:

```bash
cd notification && docker compose up -d kafka
```

Then bring up the stacks you need (Auth first if you use the gateway). Example:

```bash
cd auth && cp .env.example .env && docker compose up -d --build
cd ../catalog && docker compose up -d --build
cd ../order && docker compose up -d --build
# … notification, search, analytics, recommendation
```

Notification `consumer` runs `php artisan kafka:consume-notifications`. Other services run their own Kafka consumers (see each service README).

### Recommended startup order

Bring stacks up in this order so the gateway, broker, and Kafka consumers exist before you use the storefront or run sync commands.

| Step | What | Why |
| --- | --- | --- |
| 1 | `docker network create microservices-net` | Shared network (once) |
| 2 | `cd notification && docker compose up -d kafka` | Kafka broker for all publishers/consumers. Set **`KAFKA_SASL_PASSWORD`** in `notification/.env` (compose passes it to the broker) and the **same** value in every service `.env` that talks to Kafka (`KAFKA_SASL_USERNAME=ecommerce`, `KAFKA_SASL_ENABLED=true`). |
| 3 | `cd auth && cp .env.example .env && docker compose up -d --build` | Gateway + JWT; seeds users (see below) |
| 4 | `cd catalog && cp .env.example .env && docker compose up -d --build` | Products, stock, Filament; demo seed on empty DB |
| 5 | `cd order && cp .env.example .env && docker compose up -d --build` | Orders saga (**`consumer`**, **`scheduler`** → `saga:expire-stale-orders`) |
| 6 | Optional backends | `notification`, `search`, `recommendation`, `analytics` — each `cp .env.example .env` then `docker compose up -d --build` |
| 7 | Stripe webhooks (checkout) | `cd order && docker compose --profile stripe up -d stripe-cli` — copy `whsec_…` from logs into `order/.env`, restart `back` |
| 8 | SPAs | `cd frontend && npm install && npm run dev` (and `admin` on `:5174` if needed) |

One-shot copy-paste (minimal full path through catalog + order):

```bash
docker network create microservices-net 2>/dev/null || true
cd notification && docker compose up -d kafka
cd ../auth && cp -n .env.example .env && docker compose up -d --build
cd ../catalog && cp -n .env.example .env && docker compose up -d --build
cd ../order && cp -n .env.example .env && docker compose up -d --build
```

Then start Search / Recommendation if you use search or the assistant, and the frontend dev server.

### Seeders and demo data

| Service | When data appears | Notes |
| --- | --- | --- |
| **Auth** | Every `back` container start | `php artisan db:seed` in [auth/docker/entrypoint.sh](auth/docker/entrypoint.sh). Default admin: **`admin@example.com`** / **`password`** ([auth/README.md](auth/README.md)). |
| **Catalog** | First start on an **empty** database | `catalog:seed-demo-if-empty` in [catalog/docker/entrypoint.sh](catalog/docker/entrypoint.sh) runs demo stores/products once. Large demo JPEGs use **Git LFS** — `git lfs pull` after clone ([catalog/README.md](catalog/README.md)). |
| **Catalog (manual reset)** | When you want ids from 1 again | `docker compose exec back php artisan catalog:reset-demo-catalog` — wipes and reruns [CatalogSeeder](catalog/database/seeders/CatalogSeeder.php). Add `--republish` to emit Kafka events in the same step. |
| **Order / Search / Recommendation** | No product catalog seeder | They learn products from Kafka (`product.created` / `product.updated`). Start their **consumers** (and Catalog **outbox** relay) so events are applied. |

Other Laravel services run **`migrate`** on start; only Auth always seeds, Catalog seeds only when the DB has no catalog data.

### Refresh downstream after catalog changes

Order keeps a **local product snapshot** for checkout; Search and Recommendation keep their own projections. If you reseeded Catalog, recreated volumes, or see **“product is not available for checkout”** / empty search while Catalog API looks fine, republish catalog facts to Kafka:

```bash
cd catalog && docker compose exec back php artisan catalog:republish-product-updates
```

This touches every product so **`product.updated`** is written to the outbox. Before running it, ensure **Catalog `outbox`** (relay to Kafka) is up and downstream **consumers** are running (at least **Order** for checkout, **Search** for `/api/search`, **Recommendation** for vectors/chat).

After a full demo reset you can combine reseed + republish:

```bash
cd catalog && docker compose exec back php artisan catalog:reset-demo-catalog --republish
```

Equivalent to reset, then `catalog:republish-product-updates`.

## Services

| Service | Role | Direct HTTPS (dev) | Gateway (typical) | README |
| --- | --- | --- | --- | --- |
| Auth | JWT, routing gateway | `https://localhost` | — | [auth/README.md](auth/README.md) |
| Notification | Email, history, Kafka | `https://localhost:8443` | `/api/notifications/*` | [notification/README.md](notification/README.md) |
| Catalog | Products, stock, Filament | `https://localhost:8444` | `/api/catalog/*`, `/catalog-admin` | [catalog/README.md](catalog/README.md) |
| Order | Orders, payments, saga | `https://localhost:8445` | `/api/orders/*` | [order/README.md](order/README.md) |
| Search | Full-text search (Go) | `https://localhost:8446` | `/api/search` | [search/README.md](search/README.md) |
| Analytics | ClickHouse reports | `https://localhost:8447` | `/api/analytics/*` | [analytics/README.md](analytics/README.md) |
| Recommendation | AI chat, vectors | `https://localhost:8448` | `/api/recommendations/*` | [recommendation/README.md](recommendation/README.md) |
| Frontend | Storefront SPA | `npm run dev` → `:5173` | uses gateway | [frontend/README.md](frontend/README.md) |
| Admin | Staff SPA | `npm run dev` → `:5174` | uses gateway | [admin/README.md](admin/README.md) |

Self-signed TLS on service nginx (443 mapped to host ports above). Trust or skip verification in clients during dev. Certificates are **not** in git; generate with each service `docker/nginx/generate-certs.sh` (see [docs/development-tls-certs.md](docs/development-tls-certs.md)).

When backends run **behind the Auth gateway**, set `TRUSTED_PROXIES` in each Laravel service `.env` (comma-separated Docker/gateway CIDRs or IPs). Leave empty in `local`/`testing` for dev defaults; in production an empty value means forwarded headers from unknown clients are ignored (see each service `config/trusted_proxies.php`).

## API documentation (OpenAPI + Swagger UI)

Each backend service ships `docs/openapi.yaml` and serves Swagger UI at `/docs` (YAML at `/docs/openapi.yaml`). Through the **Auth gateway** (after `auth` compose is up), use the paths below; each UI loads the spec from the same URL prefix (works on gateway and on direct ports).

| Service | Gateway Swagger UI | Direct Swagger UI |
| --- | --- | --- |
| Auth | `https://localhost/docs` | same |
| Catalog | `https://localhost/api/catalog/docs` | `https://localhost:8444/docs` |
| Notification | `https://localhost/api/notifications/docs` | `https://localhost:8443/docs` |
| Order | `https://localhost/api/orders/docs` | `https://localhost:8445/docs` |
| Search | `https://localhost/api/search/docs` | `https://localhost:8446/docs` |
| Analytics | `https://localhost/api/analytics/docs` | `https://localhost:8447/docs` |
| Recommendation | `https://localhost/api/recommendations/docs` | `https://localhost:8448/docs` |

Kafka event payloads are documented in each service `docs/events.md`, not in OpenAPI.

After merging review remediation: see [docs/REVIEW_REMEDIATION_CHECKLIST.md](docs/REVIEW_REMEDIATION_CHECKLIST.md) for migrations, env secrets, Docker release overlay, and deploy smoke tests.

## Dev tooling

| Tool | URL |
| --- | --- |
| **Grafana** | `http://localhost:3000` — dashboard **Platform overview** (`admin` / `admin` unless overridden in `observability/.env`) |
| **Prometheus** | `http://localhost:9090` — targets `prometheus`, `jaeger`, `search` (Search must be on `microservices-net`) |
| **Jaeger UI** | `http://localhost:16686` — traces appear after backends send OTLP to `jaeger:4317` / `:4318` |
| Auth Mailhog | `http://localhost:8025` |
| Notification Mailhog | `http://localhost:8026` |
| Search load tests (k6) | [search/loadtests/](search/loadtests/) |

Observability stack: [observability/README.md](observability/README.md). `./scripts/fullstack.sh up` starts it with the backends; or run `docker compose up` inside `observability/` after creating `microservices-net`.

## Tests and CI

**Local hooks (repo root):** after `npm install`, Husky runs **pre-commit** (`lint:js`, `lint:php`, `lint:go`) and **pre-push** (`lint:all`, `test:all`). PHP lint uses `scripts/lint-php.sh`: **Laravel Pint** then **`composer phpstan`** on all six Laravel services (auth, catalog, notification, order, analytics, recommendation), continuing through every service even when an earlier one fails. Optional Analytics ClickHouse integration on pre-push requires `ANALYTICS_CLICKHOUSE_ALLOW_TRUNCATE=1` and a running ClickHouse (`TOOL-13`).

Gateway nginx guard (static): `./scripts/check-gateway-auth-headers.sh` — ensures `auth_request_set` and `X-Auth-User-*` on protected API locations.

GitHub Actions runs workflows from **`.github/workflows/<service>.yml` only**. Copies under `<service>/.github/workflows/` are kept in sync for documentation; they are not separate CI entry points.

Each service pipeline lints with `composer lint` (Pint + PHPStan where configured) and runs PHPUnit (or Go tests for Search). From a service directory:

```bash
# Laravel example
composer install && cp .env.example .env && php artisan key:generate && php artisan test

# Search (Go)
cd search && go test ./...
```

Integration tests may require Docker services (PostgreSQL, ClickHouse, Qdrant, Kafka); see the service README.

## Shared packages

| Path | Composer name | Used by |
| --- | --- | --- |
| [packages/ecommerce-kafka-consume](packages/ecommerce-kafka-consume) | `ecommerce/kafka-consume` | Order, Catalog, Notification, Analytics, Recommendation Kafka consumers |

Each service declares a Composer path repository (`../packages/ecommerce-kafka-consume`). Docker Compose bind-mounts that folder so `composer install` works inside containers. **PHP images build from the monorepo root** (`build.context: ..`) so CI and local `docker compose build` include the shared package.

## Language and conventions

Application code, API messages, and UI copy are **English**. Commits follow Conventional Commits with service `scope` (e.g. `feat(order): …`).
