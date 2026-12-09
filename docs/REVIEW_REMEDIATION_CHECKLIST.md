# REVIEW_FINDINGS remediation — what to do after merge

Branch: `fix/review-findings-remediation` (large change set). Application fixes from `REVIEW_FINDINGS_1.md` are in code; this checklist is **local verification, Docker, migrations, and production deploy**.

## 1. Git and PR

- [ ] Confirm branch is up to date with `develop` (rebase or merge as your team prefers).
- [ ] Review diff scope (all microservices + `packages/` + scripts).
- [ ] Split or single PR into `develop` (conventional commits per service if you split).
- [ ] CI must pass: `.github/workflows/<service>.yml` for each touched service.
- [ ] Do not commit `.cursor/` or local `.env` files.

## 2. Local environment (each Laravel service)

From the repo root, for **auth, notification, catalog, order, analytics, recommendation**:

```bash
cd <service>
composer install
cp .env.example .env   # if missing
php artisan key:generate
php artisan migrate --force
php artisan test
```

**Search (Go):**

```bash
./scripts/setup-go.sh   # once
./scripts/run-go.sh test ./...
```

**Frontend / Admin:**

```bash
cd frontend && npm ci && npm test -- --run && npm run build
cd admin && npm ci && npm run build
```

### PHPUnit status (expected on remediation branch)

| Service          | Notes                                      |
|------------------|--------------------------------------------|
| auth             | 52 passed, 3 skipped                       |
| order            | 73 passed, 1 skipped                       |
| catalog          | 46 passed                                  |
| notification     | 36 passed                                  |
| analytics        | 11 passed, 4 skipped                       |
| recommendation   | 44 passed, 7 skipped (Gemini integration)  |
| frontend vitest  | 5 passed                                   |

## 3. Important migrations (run after pull)

| Service  | Migration / effect |
|----------|-------------------|
| auth     | `2026_11_27_120000_remove_oauth_columns_from_users_table` — drops OAuth columns, `password` NOT NULL |
| catalog  | `stock_reservations`, outbox retry/key columns, stock check constraints |
| order    | `product_snapshots.catalog_version`, idempotency fingerprint, outbox `dead_at`, `is_published` on snapshots |

```bash
# example
docker compose exec back php artisan migrate --force
# or locally: php artisan migrate --force
```

**Auth seeder (local only):** admin `admin@example.com` / `ValidP@ss1word` (see `DatabaseSeeder`).

## 4. Shared secrets (development)

Copy from each `*/.env.example` and align **the same value** everywhere it appears:

| Variable | Used for |
|----------|----------|
| `GATEWAY_TRUST_SECRET` | HMAC on `X-Gateway-Trust` (all Laravel APIs behind gateway) |
| `KAFKA_SASL_PASSWORD` | Kafka clients + broker (fullstack/release overlays) |
| `JWT_SECRET` | auth (≥ 32 chars in production) |
| `STRIPE_*` | order payments (test keys locally) |
| `CLICKHOUSE_PASSWORD` | analytics |
| MinIO `AWS_*` | catalog object storage |

Local PHPUnit sets `GATEWAY_TRUST_SECRET=test-gateway-trust-secret` in `phpunit.xml` (no `.env` needed for tests).

## 5. Docker — local full stack

```bash
./scripts/fullstack.sh up
```

- Creates `microservices-net`, starts notification (Kafka), then other services.
- **Dev:** `COMPOSE_RELEASE=0` (default) — `APP_ENV` / `APP_DEBUG` from your `.env`.
- **Full-stack overlay:** only **Auth gateway :80 / :443**, Auth/Notification Mailhog, and observability UI ports on the host; per-service nginx (`:8443`–`:8448`) stays internal (see root [README.md](../README.md)). **Release overlay** (`COMPOSE_RELEASE=1`) resets extra published ports; gateway remains the public API edge.

Optional checks:

```bash
./scripts/check-gateway-auth-headers.sh
./scripts/check-compose-release-env.sh
```

`check-compose-published-ports.sh` expects each service `.env` to define release secrets when using the **release** overlay (see below).

## 6. Docker — production-like (VM / staging)

Set on the host before `up` or in `.env.deploy`:

```bash
export COMPOSE_RELEASE=1
# optional: COMPOSE_USE_GHCR=1
```

Each service: `docker-compose.yml` + `docker-compose.fullstack.yml` + **`docker-compose.release.yml`**.

Release overlay forces:

- `APP_ENV=production`, `APP_DEBUG=false`
- No Kafka `9092` published on `0.0.0.0`
- Required secrets in `.env` (no empty placeholders)

**Minimum production `.env` set** (see `.env.deploy.example`):

- `GATEWAY_TRUST_SECRET`, `KAFKA_SASL_PASSWORD` (identical on all consumers + broker config)
- `TRUSTED_PROXIES` — CIDRs (e.g. `172.16.0.0/12,10.0.0.0/8`), not `*`
- `JWT_SECRET`, Stripe secrets, MinIO keys, `CLICKHOUSE_PASSWORD`
- CORS: production SPA origins in `auth/docker/nginx/nginx.conf` map (not raw `$http_origin` in prod)

## 7. Deploy (Deployer)

```bash
cp .env.deploy.example .env.deploy
# edit DEPLOY_HOST, DEPLOY_REPOSITORY, DEPLOY_BRANCH, etc.
set -a && source .env.deploy && set +a
composer install
vendor/bin/dep deploy production
```

First time on VM: `vendor/bin/dep deploy:setup production`.

Shared secrets live in `shared/<service>/.env` on the server; deploy materializes them into the release (`deploy.php` → `app:materialize:env`).

Post-deploy:

```bash
SMOKE_GATEWAY_URL=https://<your-host> ./scripts/smoke-gateway.sh
```

## 8. Manual smoke (happy path)

1. Register/login on storefront (`ValidP@ss1word`-class password: 12+ chars, mixed case, number, symbol; include `phone` on `POST /register`).
2. Browse catalog (published product), add to cart, checkout with **same Idempotency-Key** on retry (`POST /api/orders` returns **201** then **200** on replay).
3. Pay (Stripe test card) — wait for saga `payment_pending`, then `GET /api/orders/{id}/payment`; webhook → `paid` / `confirmed`; order email in Mailhog (no customer notification inbox REST).
4. Admin: cancel only allowed states; paid cancel triggers refund path (test mode).
5. Search: query returns only published products.
6. Analytics: staff routes require gateway headers + analyst/admin role.

## 9. What is intentionally not in this repo

- **Google OAuth** — removed from auth (password + JWT only).
- **Kafka on public internet** — use internal network + SASL in release.
- **Root docker-compose** — per-service compose only; use `fullstack.sh`.

## 10. After you merge to `develop`

- [ ] Sync each service `README.md`, `docs/events.md`, OpenAPI if REST changed.
- [ ] Run migrations on shared staging DB.
- [ ] Rotate any secrets that ever lived in dev commits.
- [ ] Tag release / build GHCR images on `main` per `git.mdc` CI rules.

For a machine-readable tracker of finding IDs, see your local `REVIEW_FINDINGS_REMEDIATION.md` (agent store) — code items are marked done; this file is the human runbook.