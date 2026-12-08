# Auth Service

Identity, JWT session management, and HTTP gateway for the e-commerce platform.

## Overview

Auth issues and validates JSON Web Tokens, stores users and roles in PostgreSQL, and keeps token state in Redis. Nginx terminates TLS on port 443 and proxies authenticated requests to backend services. New accounts trigger a `user.registered` event on Kafka.

Customer and admin UIs are separate applications in the monorepo; they call Auth over HTTPS.

## Stack

| Component | Technology |
| --- | --- |
| Runtime | PHP 8.5, Laravel 13 |
| API auth | `tymon/jwt-auth`, Spatie Permission (email + password registration and login) |
| Database | PostgreSQL 16 |
| Cache / tokens | Redis 7 (sessions, JWT blacklist, refresh rotation) |
| Edge | Nginx (HTTP→HTTPS redirect, self-signed TLS) |
| Mail (dev) | Mailhog |
| Messaging | Kafka producer (`longlang/phpkafka`) |

## Getting started

**Prerequisites:** Docker, external network `microservices-net`, Kafka reachable at `kafka:9092` (Notification stack).

```bash
docker network create microservices-net   # once
cd notification && docker compose up -d kafka
cd ../auth
cp .env.example .env
docker compose up -d --build
```

| Endpoint | URL |
| --- | --- |
| API / gateway | `https://localhost` |
| OpenAPI (Swagger UI) | `https://localhost/docs` |
| Mailhog | `http://localhost:8025` |

Default admin (seeder, local/testing only): `admin@example.com` — see service seeder for the password.

## Documentation

| File | Description |
| --- | --- |
| [docs/openapi.yaml](docs/openapi.yaml) | REST API specification |
| [docs/events.md](docs/events.md) | Kafka topics and message payloads |
| [docs/architecture.md](docs/architecture.md) | Architecture diagrams |

## Authentication

### Tokens

- **Access token** — JWT in JSON (`access_token`), ~15 minutes TTL, claim `token_use=access`, includes `roles`.
- **Refresh token** — JWT in HttpOnly cookie `refresh_token`, ~7 days TTL, claim `token_use=refresh`, stored in Redis for rotation and revocation.

Send access tokens as `Authorization: Bearer <token>` on protected routes.

### Public endpoints

`POST /register`, `POST /login`, `POST /refresh` — rate limited per client IP (`config/auth.php` → `rate_limits`).

Passwords must be at least 12 characters with mixed case, a number, and a symbol (`Password::defaults()` in `AppServiceProvider`).

### Protected endpoints

Require valid access JWT (`auth:api`, `auth.access` middleware): `/logout`, `/me`, `/profile/*`, `/admin/*`.

`POST /profile/email-verification` sends a one-time token by email (`EmailVerificationMail`). `POST /profile/verify-email` accepts that token. Both routes are throttled per authenticated user (`auth-email-verification`, `auth-verify-email`).

## Authorization

| Role | Assignment |
| --- | --- |
| `customer` | Assigned on `POST /register` |
| `analyst` | Admin via `PATCH /admin/users/{id}/analyst` |
| `admin` | Database seeder |

Policies enforce admin-only admin routes and self-service profile updates.

## API summary

| Method | Path | Description |
| --- | --- | --- |
| POST | `/register` | Create account |
| POST | `/login` | Issue tokens |
| POST | `/refresh` | Rotate tokens (cookie) |
| POST | `/logout` | Revoke tokens |
| GET | `/me` | Current user |
| GET/PATCH | `/profile` | View / update profile |
| PUT | `/profile/password` | Change password |
| DELETE | `/profile` | Soft-delete account |
| GET | `/admin/users` | List users (admin) |
| PATCH | `/admin/users/{id}/analyst` | Grant or revoke analyst (admin) |

Request and response schemas: OpenAPI.

## Gateway

Nginx validates JWTs via internal subrequests to Laravel (`/_gateway/customer`, `/_gateway/staff`, `/_gateway/admin`) and forwards `X-Auth-User-*` headers to upstream services. Details: [docs/architecture.md](docs/architecture.md).

## Docker services

| Service | Purpose |
| --- | --- |
| `nginx` | TLS, routing, CORS |
| `back` | Laravel application |
| `sql` | PostgreSQL |
| `redis` | Token and session storage |
| `mail` | Mailhog |

## Configuration

Environment variables: see `.env.example` (`JWT_*`, `REDIS_*`, `KAFKA_*`, `GATEWAY_TRUST_SECRET`, `CORS_ALLOWED_ORIGINS`, database).

### Production / `COMPOSE_RELEASE=1`

VM deploy uses `docker-compose.release.yml` via `COMPOSE_RELEASE=1` (`scripts/fullstack.sh`, root `deploy.php`). Release overlays **pin `APP_DEBUG=false`** in Compose (host `APP_DEBUG=true` cannot override) and require secrets via `${VAR:?…}` — `docker compose config` fails if a value is missing.

Minimum **auth** `.env` on the VM (same names must match other Laravel services where noted):

| Variable | Notes |
| --- | --- |
| `JWT_SECRET` | ≥ 32 characters; not empty |
| `GATEWAY_TRUST_SECRET` | Shared with every backend + gateway trust header |
| `KAFKA_SASL_PASSWORD` | Same as Notification Kafka broker / all consumers |
| `MAIL_HOST` | Real SMTP in production (Mailhog is dev-only) |
| `TRUSTED_PROXIES` | Gateway/Docker CIDRs (e.g. `172.16.0.0/12,10.0.0.0/8`), never `*` |

Also set `APP_ENV=production` and `APP_DEBUG=false` in each service `.env`. Laravel boots with `ProductionConfigGuard` (package `ecommerce-gateway-trust`) so production still aborts if debug is on or proxies are `*`.

**Seeding:** `docker/entrypoint.sh` runs `db:seed` only when `APP_ENV` is `local` or `testing`. `DatabaseSeeder` exits immediately outside those environments — no default admin on production.

CI checks: `scripts/check-compose-release-env.sh`, `scripts/check-compose-published-ports.sh`. Deployer runs `app:deploy:validate-env` before `fullstack.sh up`. Full monorepo list: root `.env.deploy.example` and `docs/REVIEW_REMEDIATION_CHECKLIST.md` §6.

## Testing

```bash
cd auth
composer install
cp .env.example .env && php artisan key:generate
php vendor/bin/phpunit
```

Integration tests against Redis:

```bash
docker compose up -d redis sql
docker compose run --rm back php vendor/bin/phpunit --filter RedisJwtAuthTest
```

CI: `.github/workflows/auth.yml`.
